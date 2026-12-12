<?php

namespace App\Services;

class LeadEmailParser
{
    private const SENDERS = [
        'housing.com' => 'Housing.com',
        'justdial.com' => 'JustDial',
        'indiaproperty.com' => 'IndiaProperty',
        'magicbricks.com' => 'Magicbricks',
        '99acres.com' => '99acres',
        'olx.in' => 'OLX',
        'olx.com' => 'OLX',
    ];

    public function senderDomains(): array
    {
        return array_keys(self::SENDERS);
    }

    public function sourceFor(string $fromEmail): ?string
    {
        $domain = strtolower(substr(strrchr($fromEmail, '@') ?: '', 1));
        foreach (self::SENDERS as $suffix => $source) {
            if ($domain === $suffix || str_ends_with($domain, '.'.$suffix)) {
                return $source;
            }
        }

        return null;
    }

    public function parse(string $subject, string $body, string $fromEmail): ?array
    {
        if (! $this->sourceFor($fromEmail)) {
            return null;
        }
        $body = (string) preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $body);
        $text = html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/div|/tr|/li)[^>]*>#i', "\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text));
        $text = (string) preg_replace('/\n\s*\n+/', "\n", $text);

        // A portal sender alone is not evidence of a buyer enquiry. Promotional
        // emails often contain the seller's or support team's phone number.
        $contactText = $text;
        $responseSection = false;
        if (preg_match('/Details\s+of\s+(?:the\s+response|Contact\s+Made)\s*[:\-]?\s*([\s\S]+)/i', $text, $section)) {
            $contactText = mb_substr($section[1], 0, 700);
            $responseSection = true;
        } elseif (! preg_match('/(?:^|\n)\s*(?:buyer\s+|customer\s+|contact\s+|lead\s+|sender[\x{2019}\']?s\s+)?name\s*[:\-]/iu', $text)) {
            return null;
        }

        $phone = null;
        if (preg_match('/(?:mobile|phone|contact|cell)[^\n\d+]{0,25}((?:\+?91[\s-]?)?[6-9](?:[\s-]?\d){9})(?!\d)/i', $contactText, $m)
            || ($responseSection && preg_match('/(?<!\d)((?:\+?91[\s-]?)?[6-9](?:[\s-]?\d){9})(?!\d)/', $contactText, $m))) {
            $phone = preg_replace('/[^\d+]/', '', $m[1]);
        }
        if (! $phone) {
            return null;
        }

        $name = null;
        if (preg_match('/(?:^|\n)\s*(?:buyer\s+|customer\s+|contact\s+|lead\s+|sender[\x{2019}\']?s\s+)?name\s*[:\-]\s*([^\n]{2,100})/iu', $text, $m)) {
            $name = trim($m[1]);
        } elseif ($this->sourceFor($fromEmail) === '99acres'
            && preg_match('/Details\s+of\s+the\s+response\s*[:\-]?\s*\n+\s*([^\n]{2,100})/i', $text, $m)) {
            $candidate = trim($m[1]);
            if (! str_contains($candidate, '@') && ! preg_match('/^[+\d]/', $candidate)) {
                $name = $candidate;
            }
        }
        if ($name) {
            $name = trim((string) preg_replace('/\s*(?:\[(?:dealer|individual|buyer|owner)\]|\((?:dealer|individual|buyer|owner)\))\s*$/i', '', $name));
        }

        $senderDomain = strtolower(substr(strrchr($fromEmail, '@') ?: '', 1));
        $email = null;
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $all)) {
            foreach ($all[0] as $candidate) {
                $domain = strtolower(substr(strrchr($candidate, '@'), 1));
                if ($domain !== $senderDomain && ! str_contains($domain, 'magicbricks') && ! str_contains($domain, '99acres') && ! str_contains($domain, 'olx')) {
                    $email = $candidate;
                    break;
                }
            }
        }

        return [
            'name' => mb_substr($name ?: $phone, 0, 150),
            'phone' => mb_substr($phone, 0, 40),
            'email' => $email,
            'campaign' => mb_substr($subject, 0, 250),
            'inquiry' => mb_substr($text, 0, 1500),
        ];
    }
}
