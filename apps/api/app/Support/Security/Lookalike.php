<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Support\Str;

/**
 * Names and email domains that look like a bank, a government body or a big
 * brand (Sprint 54B, ADR-0152). Used to hold workspace names that could be used
 * for phishing, and to warn about lookalike senders in the inbox.
 *
 * It folds the tricks phishers use: other alphabets and accents, digits for
 * letters (0→o, 1→l, 5→s), "rn" for "m", "vv" for "w", and extra words or
 * punctuation ("fnb-secure-login"). A one-letter typo of a longer name also
 * counts ("capitek").
 */
final class Lookalike
{
    /**
     * Protected names, folded. The key is what we compare; the value is the
     * name people know.
     *
     * @var array<string, string>
     */
    public const PROTECTED = [
        // South African banks and payments
        'absa' => 'Absa', 'fnb' => 'FNB', 'firstnationalbank' => 'First National Bank', 'capitec' => 'Capitec', 'nedbank' => 'Nedbank',
        'standardbank' => 'Standard Bank', 'discoverybank' => 'Discovery Bank', 'investec' => 'Investec', 'tymebank' => 'TymeBank',
        'africanbank' => 'African Bank', 'bidvest' => 'Bidvest Bank', 'sasfin' => 'Sasfin', 'ubank' => 'Ubank', 'postbank' => 'Postbank',
        'payfast' => 'PayFast', 'yoco' => 'Yoco', 'ozow' => 'Ozow', 'paystack' => 'Paystack', 'snapscan' => 'SnapScan', 'zapper' => 'Zapper',
        'paypal' => 'PayPal', 'visa' => 'Visa', 'mastercard' => 'Mastercard',
        // Government and public bodies
        'sars' => 'SARS', 'sassa' => 'SASSA', 'saps' => 'SAPS', 'govza' => 'gov.za', 'government' => 'Government', 'homeaffairs' => 'Home Affairs',
        'labourdepartment' => 'Department of Employment and Labour', 'uif' => 'UIF', 'cipc' => 'CIPC', 'eskom' => 'Eskom', 'nsfas' => 'NSFAS',
        'informationregulator' => 'Information Regulator', 'reservebank' => 'Reserve Bank', 'sarb' => 'SARB', 'fsca' => 'FSCA', 'popia' => 'POPIA',
        // Big brands people trust in email
        'vodacom' => 'Vodacom', 'mtn' => 'MTN', 'telkom' => 'Telkom', 'cellc' => 'Cell C', 'takealot' => 'Takealot', 'shoprite' => 'Shoprite',
        'checkers' => 'Checkers', 'woolworths' => 'Woolworths', 'picknpay' => 'Pick n Pay', 'multichoice' => 'MultiChoice', 'dstv' => 'DStv',
        'discovery' => 'Discovery', 'oldmutual' => 'Old Mutual', 'sanlam' => 'Sanlam', 'momentum' => 'Momentum', 'liberty' => 'Liberty',
        'microsoft' => 'Microsoft', 'office365' => 'Office 365', 'outlook' => 'Outlook', 'google' => 'Google', 'gmail' => 'Gmail', 'apple' => 'Apple',
        'icloud' => 'iCloud', 'amazon' => 'Amazon', 'netflix' => 'Netflix', 'facebook' => 'Facebook', 'meta' => 'Meta', 'whatsapp' => 'WhatsApp',
        'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'docusign' => 'DocuSign', 'dropbox' => 'Dropbox', 'xero' => 'Xero', 'sage' => 'Sage',
        'dhl' => 'DHL', 'fedex' => 'FedEx', 'ups' => 'UPS', 'postoffice' => 'Post Office', 'unifiedworkhub' => 'Unified Work Hub',
    ];

    /** Banks, payments and government: their name anywhere in a workspace name is held for a look. */
    private const HIGH_RISK = ['absa', 'fnb', 'firstnationalbank', 'capitec', 'nedbank', 'standardbank', 'discoverybank', 'investec', 'tymebank',
        'africanbank', 'postbank', 'payfast', 'ozow', 'paystack', 'snapscan', 'paypal', 'mastercard', 'sars', 'sassa', 'saps', 'govza',
        'homeaffairs', 'cipc', 'nsfas', 'reservebank', 'sarb', 'fsca', 'unifiedworkhub'];

    /** Words phishers add to a brand: "FNB secure", "Microsoft support", "netflix-billing". */
    private const BAIT = ['secure', 'security', 'login', 'signin', 'online', 'verify', 'verification', 'account', 'accounts', 'support', 'helpdesk',
        'refund', 'refunds', 'update', 'alert', 'alerts', 'service', 'services', 'billing', 'wallet', 'rewards', 'claim', 'claims', 'bank', 'banking',
        'pay', 'payment', 'payments', 'official', 'team', 'notice', 'mail', 'id', 'auth', 'portal', 'care', 'customer', 'help', 'admin', 'office'];

    /** Look-alike characters, after accents are removed. */
    private const FOLD = ['0' => 'o', '1' => 'l', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '@' => 'a', '$' => 's', '|' => 'l', '!' => 'i'];

    /** The protected name a workspace or company name looks like, or null. */
    public static function name(string $name): ?string
    {
        $words = self::words($name);
        if ($words === []) {
            return null;
        }
        $whole = implode('', $words);
        foreach (self::PROTECTED as $key => $label) {
            if (self::same($whole, $key)) {
                return $label;
            }
            foreach ($words as $i => $word) {
                $rest = array_values(array_diff_key($words, [$i => true]));
                if (self::same($word, $key) && (in_array($key, self::HIGH_RISK, true) || array_intersect($rest, self::BAIT) !== [])) {
                    return $label;
                }
                if (self::joinedWithBait($word, $key)) {
                    return $label;
                }
            }
        }

        return null;
    }

    /**
     * The protected brand an email domain imitates, or null. The brand's own
     * domains (fnb.co.za, mail.google.com) are not imitations.
     */
    public static function domain(string $domain): ?string
    {
        $domain = mb_strtolower(trim($domain, '. '));
        $labels = explode('.', $domain);
        if (count($labels) < 2) {
            return null;
        }
        $registrable = self::registrable($labels);
        $plain = (string) preg_replace('/[^a-z0-9]/', '', Str::ascii($registrable));
        $tokens = [];
        foreach ($labels as $l) {
            foreach (preg_split('/[-_]/', $l) ?: [] as $t) {
                $tokens[] = self::fold($t);
            }
        }
        foreach (self::PROTECTED as $key => $label) {
            if ($plain === $key) {
                return null; // the brand's own domain, spelt plainly
            }
            if (self::same(self::fold($registrable), $key)) {
                return $label;
            }
            foreach ($tokens as $t) {
                if ($t !== '' && (self::same($t, $key) || self::joinedWithBait($t, $key)) && strlen($key) >= 3) {
                    return $label;
                }
            }
        }

        return null;
    }

    /** Whether two names are near-identical after folding (a lookalike of the company's own domain). */
    public static function similar(string $a, string $b): bool
    {
        $a = self::fold($a);
        $b = self::fold($b);

        return $a !== '' && $b !== '' && $a !== $b && strlen($b) >= 4 && levenshtein($a, $b) <= (strlen($b) >= 8 ? 2 : 1);
    }

    /** Lower-case letters and digits only, with lookalikes folded. */
    public static function fold(string $value): string
    {
        $value = mb_strtolower(Str::ascii($value));
        $value = strtr($value, self::FOLD);
        $value = str_replace(['rn', 'vv'], ['m', 'w'], $value);

        return (string) preg_replace('/[^a-z0-9]/', '', $value);
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $parts = preg_split('/[^\p{L}\p{N}@$|!]+/u', $name) ?: [];

        return array_values(array_filter(array_map(self::fold(...), $parts), static fn (string $w): bool => $w !== ''));
    }

    /** Equal, or a one-letter slip of a longer name ("capitek", "nedbamk"). */
    private static function same(string $value, string $key): bool
    {
        return $value === $key || (strlen($key) >= 6 && abs(strlen($value) - strlen($key)) <= 1 && levenshtein($value, $key) === 1);
    }

    /** "fnbsecure", "absaonline", "microsoftsupport": the brand glued to a bait word. */
    private static function joinedWithBait(string $word, string $key): bool
    {
        foreach (self::BAIT as $bait) {
            if ($word === $key.$bait || $word === $bait.$key) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $labels */
    private static function registrable(array $labels): string
    {
        $n = count($labels);
        // co.za, org.za, gov.za, com.au and the like: the name is one label further in.
        $second = ['co', 'org', 'gov', 'net', 'ac', 'com', 'web', 'nom'];
        if ($n >= 3 && strlen($labels[$n - 1]) === 2 && in_array($labels[$n - 2], $second, true)) {
            return $labels[$n - 3];
        }

        return $labels[$n - 2];
    }
}
