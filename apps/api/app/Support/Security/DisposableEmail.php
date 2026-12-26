<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Throwaway email addresses (Sprint 54B, ADR-0152). People who sign up with
 * one usually mean to abuse the free trial or send spam from it, and we can't
 * reach them about their account. The list covers the services used most; it
 * also matches their sub-domains.
 */
final class DisposableEmail
{
    /** @var list<string> */
    public const DOMAINS = [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonaddy.me', 'burnermail.io', 'byom.de', 'mail-temp.com',
        'dispostable.com', 'discard.email', 'dropmail.me', 'emailondeck.com', 'emailfake.com', 'fakeinbox.com', 'fakemail.net', 'getairmail.com',
        'getnada.com', 'nada.email', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamail.biz', 'guerrillamail.de',
        'guerrillamailblock.com', 'sharklasers.com', 'grr.la', 'spam4.me', 'pokemail.net', 'harakirimail.com', 'inboxbear.com', 'inboxkitten.com',
        'jetable.org', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailinator.net', 'mailinator2.com', 'mailnesia.com', 'mailpoof.com',
        'mailsac.com', 'mintemail.com', 'mohmal.com', 'moakt.com', 'mytemp.email', 'mvrht.net', 'temp-mail.org', 'temp-mail.io', 'tempmail.com',
        'tempmail.net', 'tempmail.dev', 'tempmailo.com', 'tempmail.plus', 'tempr.email', 'tmpmail.org', 'tmpmail.net', 'tempinbox.com',
        'throwawaymail.com', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'trash-mail.com', 'wegwerfmail.de', 'yopmail.com', 'yopmail.net',
        'yopmail.fr', 'cool.fr.nf', 'jetable.fr.nf', 'mailnull.com', 'spamgourmet.com', 'spambox.us', 'spamdecoy.net', 'tempail.com',
        'emailtemporanea.net', 'correotemporal.org', 'minuteinbox.com', 'luxusmail.org', 'linshiyouxiang.net', 'mail.tm', 'internxt.com',
        'fexpost.com', 'fexbox.org', 'rover.info', 'vomoto.com', 'mailto.plus', 'chacuo.net', 'tempmailaddress.com', 'emailnax.com',
        'disposablemail.com', 'easytrashmail.com', 'zetmail.com', 'cuvox.de', 'armyspy.com', 'dayrep.com', 'einrot.com', 'fleckens.hu',
        'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com', 'teleworm.us', 'mailforspam.com', 'spamfree24.org', 'boximail.com',
        'tafmail.com', 'kzccv.com', 'qiott.com', 'wuuvo.com', 'tmail.ws', 'tmails.net', 'smailpro.com', 'emltmp.com', 'besttempmail.com',
    ];

    public static function is(string $email): bool
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $domain = mb_strtolower(trim(substr($email, $at + 1), '. '));
        foreach (self::DOMAINS as $d) {
            if ($domain === $d || str_ends_with($domain, '.'.$d)) {
                return true;
            }
        }

        return false;
    }
}
