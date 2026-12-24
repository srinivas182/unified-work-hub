<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services\Website;

use App\Modules\Identity\Jobs\SendWebsiteQuestionToHq;
use App\Support\Ai\LanguageModel;
use App\Support\Http\ProblemException;

/**
 * The website bot (Sprint 30E, ADR-0081). Answers only from our own
 * answers and prices; when they don't cover a question it says so and offers
 * WhatsApp, a demo or "build my hub" instead of guessing.
 */
final readonly class WebsiteBot
{
    /** Below this, without AI, we don't trust the match. */
    private const MATCH = 0.5;

    public function __construct(private Knowledge $knowledge, private LanguageModel $model) {}

    /**
     * @param  list<array{role: 'visitor'|'bot', text: string}>  $history  the last few turns, for follow-ups
     * @return array{answer: string|null, sources: list<string>, covered: bool, suggest: list<'build'|'demo'|'whatsapp'>}
     */
    public function ask(string $question, array $history = []): array
    {
        $clean = self::redact($question);
        $context = trim(implode(' ', array_map(fn (array $h): string => $h['role'] === 'visitor' ? self::redact($h['text']) : '', array_slice($history, -4))).' '.$clean);
        $sources = $this->knowledge->closest($context);
        $suggest = self::suggestFor($clean);

        $answer = null;
        $used = [];
        if ($sources !== [] && $this->model->available()) {
            [$answer, $used] = $this->fromModel($clean, $history, $sources);
        } elseif ($sources !== [] && $sources[0]['score'] >= self::MATCH) {
            $answer = $sources[0]['answer'];
            $used = [$sources[0]['id']];
        }

        if ($answer === null) {
            SendWebsiteQuestionToHq::dispatch($clean); // so HQ can write the answer next time
            $suggest = array_values(array_unique([...$suggest, 'whatsapp', 'demo']));
        }

        return ['answer' => $answer, 'sources' => $used, 'covered' => $answer !== null, 'suggest' => $suggest];
    }

    /**
     * @param  list<array{role: 'visitor'|'bot', text: string}>  $history
     * @param  list<array{id: string, question: string, answer: string, score: float}>  $sources
     * @return array{0: string|null, 1: list<string>}
     */
    private function fromModel(string $question, array $history, array $sources): array
    {
        $facts = implode("\n", array_map(fn (array $s): string => "[{$s['id']}] {$s['question']} — {$s['answer']}", $sources));
        $system = "You answer visitors' questions on the Unified Work Hub website.\n"
            ."Use ONLY these facts. Never add prices, features, dates or promises that aren't in them.\n"
            ."If the facts don't answer the question, reply with exactly: NOT_COVERED\n"
            ."Otherwise answer in one to three short, plain sentences (South African English), then on the last line write SOURCES: and the ids in brackets you used, like SOURCES: [trial] [pay].\n\n"
            ."Facts:\n{$facts}";
        $messages = [];
        foreach (array_slice($history, -4) as $h) {
            // Every turn is redacted: the browser sends the "bot" turns too, so they could carry contact details (Sprint 31A).
            $messages[] = ['role' => $h['role'] === 'visitor' ? 'user' : 'assistant', 'content' => self::redact($h['text'])];
        }
        $messages[] = ['role' => 'user', 'content' => $question];
        try {
            $reply = trim($this->model->complete($system, $messages, 400));
        } catch (ProblemException) {
            return $sources[0]['score'] >= self::MATCH ? [$sources[0]['answer'], [$sources[0]['id']]] : [null, []];
        }
        if ($reply === '' || str_contains($reply, 'NOT_COVERED')) {
            return [null, []];
        }
        $ids = array_column($sources, 'id');
        preg_match_all('/\[([a-z0-9_-]+)\]/i', (string) strrchr($reply, "\n") ?: $reply, $m);
        $used = array_values(array_intersect(array_unique($m[1]), $ids));
        if ($used === []) {
            return [null, []]; // an answer that cites none of our facts isn't shown
        }
        $text = trim((string) preg_replace('/\s*SOURCES:.*$/s', '', $reply));

        return [$text !== '' ? $text : null, $used];
    }

    /**
     * What to offer next, from the words the visitor used.
     *
     * @return list<'build'|'demo'|'whatsapp'>
     */
    private static function suggestFor(string $question): array
    {
        $q = mb_strtolower($question);
        $out = [];
        if (preg_match('/\b(try|trial|start|set ?up|build|sign ?up|free)\b/u', $q) === 1) {
            $out[] = 'build';
        }
        if (preg_match('/\b(demo|show me|call|meeting|walk ?through|talk to)\b/u', $q) === 1) {
            $out[] = 'demo';
        }
        if (preg_match('/\b(person|human|someone|whatsapp|sales|agent)\b/u', $q) === 1) {
            $out[] = 'whatsapp';
        }

        return $out;
    }

    /** Takes out email addresses and phone numbers before the question goes anywhere (POPIA). */
    public static function redact(string $text): string
    {
        $text = (string) preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[email]', $text);
        $text = (string) preg_replace('/(?<!\w)\+?\d[\d\s-]{7,}\d/u', '[phone]', $text);

        return mb_substr(trim($text), 0, 500);
    }
}
