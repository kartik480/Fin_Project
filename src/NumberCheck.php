<?php
declare(strict_types=1);

/** Tests the FORMAT of a PAN, GSTIN or IFSC. No database and no network. It cannot tell whether a number exists. Never log or save the input. */
final class NumberCheck
{
    public const TYPES = ['PAN' => 10, 'GSTIN' => 15, 'IFSC' => 11];

    // Income Tax Department, "How PAN is formed" (incometaxindia.gov.in, reviewed 26 October 2026)
    private const HOLDERS = ['A' => 'Association of Persons', 'B' => 'Body of Individuals', 'C' => 'Company', 'F' => 'Firm or Limited Liability Partnership', 'G' => 'Government agency',
        'H' => 'Hindu Undivided Family', 'J' => 'Artificial Juridical Person', 'L' => 'Local authority', 'P' => 'Individual', 'T' => 'Trust'];

    // GST portal's own list for registration, reg.gst.gov.in/master/states, read on 24 December 2026
    private const STATES = ['01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
        '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand',
        '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep',
        '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory'];

    /** Without spaces and hidden characters, in capitals. */
    public static function clean(string $s): string { return strtoupper(preg_replace('/[\s\p{Z}\p{C}]+/u', '', mb_scrub($s))); }

    /** 12 digits together, in any script and with any marks between them, may be an Aadhaar number. */
    public static function mayBeAadhaar(string $s): bool { return (bool)preg_match('/(?<!\p{Nd})\p{Nd}{12}(?!\p{Nd})/u', preg_replace('/[^\p{L}\p{N}]+/u', '', mb_scrub($s))); }

    /** $number is already clean. Returns ['wrong' => the rules that failed, 'facts' => [name => value], 'masked' => last 4 characters, only when the length is right] */
    public static function check(string $type, string $number): array
    {
        $n = self::TYPES[$type];
        if (mb_strlen($number) !== $n) return ['wrong' => ["The length is wrong. This number must have $n characters."], 'facts' => [], 'masked' => null];
        $wrong = preg_match('/^[A-Z0-9]+\z/', $number) ? match ($type) { 'PAN' => self::pan($number), 'GSTIN' => self::gstin($number), 'IFSC' => self::ifsc($number) } : ['Only the letters A to Z and the digits 0 to 9 are allowed.'];
        $facts = $wrong ? [] : match ($type) {
            'PAN' => ['Holder type' => self::HOLDERS[$number[3]], 'Last letter' => 'Not tested, because its formula is not public'],
            'GSTIN' => ['State' => self::STATES[substr($number, 0, 2)], 'Holder type' => self::HOLDERS[$number[5]], 'Last letter of the PAN' => 'Not tested, because its formula is not public'],
            'IFSC' => ['Bank' => Statement::BANKS[substr($number, 0, 4)] ?? 'bank code not in our list'],
        };
        return ['wrong' => $wrong, 'facts' => $facts, 'masked' => str_repeat('•', $n - 4) . mb_substr($number, -4)];
    }

    private static function pan(string $p, int $before = 0): array
    {
        $at = fn(int $i) => $i + $before;
        return array_keys(array_filter([
            "Characters {$at(1)} to {$at(3)} must be letters." => !preg_match('/^[A-Z]{3}/', $p),
            "Character {$at(4)} is not a known holder type." => !isset(self::HOLDERS[$p[3]]),
            "Character {$at(5)} must be a letter." => !ctype_alpha($p[4]),
            "Characters {$at(6)} to {$at(9)} must be digits from 0001 to 9999." => !ctype_digit(substr($p, 5, 4)) || substr($p, 5, 4) === '0000',
            "Character {$at(10)} must be a letter." => !ctype_alpha($p[9]),
        ]));
    }

    private static function gstin(string $g): array
    {
        return [...isset(self::STATES[substr($g, 0, 2)]) ? [] : ['Characters 1 and 2 are not a current state code.'], ...self::pan(substr($g, 2, 10), 2),
            ...$g[13] === 'Z' ? [] : ['Character 14 is not the usual Z.'], ...$g[14] === self::checkCharacter($g) ? [] : ['Character 15, the check character, does not match the others.']];
    }

    /** Luhn mod 36: factors 1 and 2 in turn, and both base-36 digits of each product are added. No official page with this formula was found; it matched all 219 GSTINs that one large company publishes. */
    private static function checkCharacter(string $g): string
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) { $x = intval($g[$i], 36) * (1 + $i % 2); $sum += intdiv($x, 36) + $x % 36; }
        return strtoupper(base_convert((string)((36 - $sum % 36) % 36), 10, 36));
    }

    private static function ifsc(string $c): array
    {
        return [...ctype_alpha(substr($c, 0, 4)) ? [] : ['Characters 1 to 4 must be letters.'], ...$c[4] === '0' ? [] : ['Character 5 must be the digit 0.']];
    }
}
