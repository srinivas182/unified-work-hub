<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Banking;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankFeed;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Bank feeds through Stitch (Sprint 33C, ADR-0092).
 *
 * The group connects its Stitch keys under Integrations → Bank feeds. Then a
 * person links each bank account once: they sign in to their bank on
 * Stitch's page (OAuth with PKCE), we keep only the refresh token, encrypted,
 * and transactions are fetched by the scheduler and by "Get new transactions".
 * They go through the same de-duplication and matching as imported statements.
 *
 * @phpstan-import-type Parsed from StatementParser
 */
final readonly class BankFeeds
{
    public const PROVIDER = 'stitch';

    private const TOKEN_URL = 'https://secure.stitch.money/connect/token';

    private const AUTHORIZE_URL = 'https://secure.stitch.money/connect/authorize';

    private const GRAPHQL_URL = 'https://api.stitch.money/graphql';

    private const SCOPES = 'openid offline_access accounts transactions balances';

    /** Fetch every six hours; transactions from the last 45 days each time (duplicates are skipped). */
    public const EVERY_HOURS = 6;

    private const QUERY = <<<'GQL'
        query BankFeed($first: UInt) {
          user {
            bankAccounts {
              id
              name
              accountNumber
              transactions(first: $first) {
                edges { node { id amount { quantity } reference description date runningBalance { quantity } } }
              }
            }
          }
        }
        GQL;

    public function __construct(
        private IntegrationConnections $connections,
        private BankStatements $statements,
        private Matcher $matcher,
        private AuditTrail $audit,
    ) {}

    /** Can this company connect feeds (are the group's Stitch keys connected)? */
    public function available(string $companyId): bool
    {
        return $this->connections->for($companyId, self::PROVIDER) !== null;
    }

    public function feed(BankAccount $bankAccount): ?BankFeed
    {
        return BankFeed::query()->where('bank_account_id', $bankAccount->id)->first();
    }

    /** The address to send the person to, to sign in to their bank through Stitch. */
    public function connectUrl(BankAccount $bankAccount, string $redirectUri, string $userId): string
    {
        $keys = $this->keys($bankAccount->company_id);
        $state = Str::random(40);
        $verifier = Str::random(64);
        Cache::put('bank-feed:'.$state, ['bank_account_id' => $bankAccount->id, 'company_id' => $bankAccount->company_id, 'verifier' => $verifier, 'user' => $userId, 'redirect' => $redirectUri], now()->addMinutes(15));

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $keys['client_id'], 'scope' => self::SCOPES, 'response_type' => 'code', 'redirect_uri' => $redirectUri,
            'state' => $state, 'nonce' => Str::random(32), 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Finish linking after the bank sign-in: swap the code for tokens, keep the
     * refresh token, and fetch the first transactions.
     *
     * @return array{feed: BankFeed, added: int, auto_matched: int}
     */
    public function complete(string $code, string $state, string $userId): array
    {
        /** @var array{bank_account_id: string, company_id: string, verifier: string, user: string, redirect: string}|null $pending */
        $pending = Cache::pull('bank-feed:'.$state);
        if ($pending === null || $pending['user'] !== $userId) {
            throw new ProblemException(422, 'feed-expired', 'That took too long', 'Start again with “Connect a bank feed”.');
        }
        $bankAccount = BankAccount::query()->find($pending['bank_account_id']) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That bank account isn’t here.');
        $keys = $this->keys($bankAccount->company_id);
        $tokens = $this->token($keys, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $pending['redirect'], 'code_verifier' => $pending['verifier']]);
        $feed = BankFeed::query()->updateOrCreate(['bank_account_id' => $bankAccount->id], [
            'company_id' => $bankAccount->company_id, 'provider' => self::PROVIDER, 'refresh_token' => $tokens['refresh_token'], 'status' => 'connected',
            'last_error' => null, 'connected_by' => $userId,
        ]);
        DB::table('acc_bank_feed_runs')->upsert([['feed_id' => $feed->id, 'group_id' => $feed->group_id, 'next_run_at' => now()]], ['feed_id'], ['next_run_at']);
        $this->audit->record('accounting.bank_feed.connected', 'bank_account', $bankAccount->id, changes: ['after' => ['provider' => self::PROVIDER]], companyId: $bankAccount->company_id);
        $result = $this->fetch($feed, $bankAccount, $keys, $tokens['access_token']);

        return ['feed' => $feed, ...$result];
    }

    /**
     * Fetch new transactions now.
     *
     * @return array{added: int, auto_matched: int}
     */
    public function sync(BankFeed $feed): array
    {
        $bankAccount = BankAccount::query()->findOrFail($feed->bank_account_id);
        try {
            $keys = $this->keys($bankAccount->company_id);
            $tokens = $this->token($keys, ['grant_type' => 'refresh_token', 'refresh_token' => $feed->refresh_token]);
        } catch (ProblemException $e) {
            $feed->update(['status' => $e->status === 401 ? 'reconnect' : $feed->status, 'last_error' => mb_substr($e->detail, 0, 300)]);
            throw $e;
        }
        $feed->update(['refresh_token' => $tokens['refresh_token']]); // refresh tokens are used once

        return $this->fetch($feed, $bankAccount, $keys, $tokens['access_token']);
    }

    public function disconnect(BankFeed $feed): void
    {
        DB::table('acc_bank_feed_runs')->where('feed_id', $feed->id)->delete();
        $this->audit->record('accounting.bank_feed.disconnected', 'bank_account', $feed->bank_account_id, companyId: $feed->company_id);
        $feed->delete();
    }

    /**
     * @param  array{client_id: string, client_secret: string}  $keys
     * @return array{added: int, auto_matched: int}
     */
    private function fetch(BankFeed $feed, BankAccount $bankAccount, array $keys, string $accessToken): array
    {
        try {
            $response = $this->http()->withToken($accessToken)->post(self::GRAPHQL_URL, ['query' => self::QUERY, 'variables' => ['first' => 500]]);
        } catch (ConnectionException) {
            return $this->failed($feed, 'We couldn’t reach Stitch. We’ll try again shortly.');
        }
        if (! $response->successful() || $response->json('errors') !== null) {
            return $this->failed($feed, 'Stitch couldn’t send the transactions ('.$response->status().'). We’ll try again shortly.');
        }
        /** @var list<array<string, mixed>> $accounts */
        $accounts = (array) ($response->json('data.user.bankAccounts') ?? []);
        $account = $this->pick($accounts, $feed, $bankAccount);
        if ($account === null) {
            return $this->failed($feed, 'The bank didn’t share this account. Connect the feed again and tick this account.');
        }
        $lines = [];
        $since = SaDate::todayImmutable()->subDays(45)->toDateString();
        foreach ((array) ($account['transactions']['edges'] ?? []) as $edge) {
            $node = is_array($edge) && is_array($edge['node'] ?? null) ? $edge['node'] : null;
            $date = is_array($node) ? StatementParser::date(substr((string) ($node['date'] ?? ''), 0, 10)) : null;
            $amount = is_array($node) ? StatementParser::amount((string) ($node['amount']['quantity'] ?? '')) : null;
            if ($node === null || $date === null || $amount === null || $date < $since) {
                continue;
            }
            $balance = isset($node['runningBalance']['quantity']) ? StatementParser::amount((string) $node['runningBalance']['quantity']) : null;
            $description = trim((string) ($node['description'] ?? '')) ?: trim((string) ($node['reference'] ?? '')) ?: 'No description';
            $lines[] = ['date' => $date, 'description' => mb_substr($description, 0, 300), 'reference' => isset($node['reference']) && $node['reference'] !== '' ? mb_substr((string) $node['reference'], 0, 120) : null,
                'amount_minor' => $amount, 'balance_minor' => $balance, 'fitid' => isset($node['id']) ? 'stitch:'.$node['id'] : null];
        }
        usort($lines, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);
        $import = $this->statements->store($bankAccount, 'feed', null, $lines, null);
        $auto = $import->added === 0 ? 0 : $this->matcher->autoMatch($bankAccount, array_values(BankLine::query()->where('import_id', $import->id)->where('status', 'new')->orderBy('date')->get()->all()));
        $feed->update(['status' => 'connected', 'last_synced_at' => Carbon::now(), 'last_error' => null, 'external_account_id' => isset($account['id']) ? mb_substr((string) $account['id'], 0, 200) : null]);
        DB::table('acc_bank_feed_runs')->where('feed_id', $feed->id)->update(['next_run_at' => now()->addHours(self::EVERY_HOURS)]);

        return ['added' => $import->added, 'auto_matched' => $auto];
    }

    /**
     * The shared account that is this bank account: the one linked before, else by the last 4 digits, else the only one.
     *
     * @param  list<array<string, mixed>>  $accounts
     * @return array<string, mixed>|null
     */
    private function pick(array $accounts, BankFeed $feed, BankAccount $bankAccount): ?array
    {
        foreach ($accounts as $a) {
            if ($feed->external_account_id !== null && ($a['id'] ?? null) === $feed->external_account_id) {
                return $a;
            }
        }
        if ($bankAccount->number_last4 !== null) {
            foreach ($accounts as $a) {
                if (str_ends_with(preg_replace('/\D/', '', (string) ($a['accountNumber'] ?? '')) ?? '', $bankAccount->number_last4)) {
                    return $a;
                }
            }
        }

        return count($accounts) === 1 ? $accounts[0] : null;
    }

    /** @return array{added: int, auto_matched: int} */
    private function failed(BankFeed $feed, string $message): array
    {
        $feed->update(['last_error' => $message]);
        DB::table('acc_bank_feed_runs')->where('feed_id', $feed->id)->update(['next_run_at' => now()->addHour()]);

        return ['added' => 0, 'auto_matched' => 0];
    }

    /**
     * @param  array{client_id: string, client_secret: string}  $keys
     * @param  array<string, string>  $grant
     * @return array{access_token: string, refresh_token: string}
     */
    private function token(array $keys, array $grant): array
    {
        try {
            $response = $this->http()->asForm()->post(self::TOKEN_URL, [...$grant, 'client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret']]);
        } catch (ConnectionException) {
            throw new ProblemException(503, 'feed-unreachable', 'Stitch can’t be reached', 'We couldn’t reach Stitch. Try again shortly.');
        }
        if (in_array($response->status(), [400, 401], true)) {
            throw new ProblemException(401, 'feed-reconnect', 'Sign in to the bank again', 'The bank asked you to sign in again. Choose “Reconnect” on the bank account.');
        }
        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token');
        if (! $response->successful() || ! is_string($access) || ! is_string($refresh)) {
            throw new ProblemException(502, 'feed-error', 'Stitch answered with an error', 'Stitch answered with an error ('.$response->status().'). Try again shortly.');
        }

        return ['access_token' => $access, 'refresh_token' => $refresh];
    }

    /** @return array{client_id: string, client_secret: string} */
    private function keys(string $companyId): array
    {
        $connection = $this->connections->for($companyId, self::PROVIDER);
        if ($connection === null || ! isset($connection['credentials']['client_id'], $connection['credentials']['client_secret'])) {
            throw new ProblemException(409, 'feeds-not-connected', 'Bank feeds aren’t connected', 'Connect Stitch under Integrations → Bank feeds first.');
        }

        return ['client_id' => $connection['credentials']['client_id'], 'client_secret' => $connection['credentials']['client_secret']];
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(8)->acceptJson();
    }
}
