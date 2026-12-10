<?php

/*
 * Amount-in-words for invoices, using the Indian numbering system (thousand, lakh, crore).
 * Pure PHP, so it does not need the "intl" extension that Laravel's Number::spell() requires.
 *
 *   amount_in_words(368.40)    => "Three Hundred Sixty Eight and Forty Paise"
 *   amount_in_words(125000)    => "One Lakh Twenty Five Thousand"
 */

if (!function_exists('number_to_indian_words')) {
    function number_to_indian_words(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $belowHundred = function (int $n) use ($ones, $tens): string {
            if ($n < 20) {
                return $ones[$n];
            }
            return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        };

        $belowThousand = function (int $n) use ($ones, $belowHundred): string {
            $words = [];
            if ($n >= 100) {
                $words[] = $ones[intdiv($n, 100)] . ' Hundred';
                $n %= 100;
            }
            if ($n > 0) {
                $words[] = $belowHundred($n);
            }
            return implode(' ', $words);
        };

        $parts = [];
        $crore = intdiv($number, 10000000);
        $number %= 10000000;
        $lakh = intdiv($number, 100000);
        $number %= 100000;
        $thousand = intdiv($number, 1000);
        $number %= 1000;

        if ($crore > 0) {
            // Amounts of 100 crore and above: spell the crore count recursively.
            $parts[] = ($crore >= 100 ? number_to_indian_words($crore) : $belowHundred($crore)) . ' Crore';
        }
        if ($lakh > 0) {
            $parts[] = $belowHundred($lakh) . ' Lakh';
        }
        if ($thousand > 0) {
            $parts[] = $belowHundred($thousand) . ' Thousand';
        }
        if ($number > 0) {
            $parts[] = $belowThousand($number);
        }

        return implode(' ', $parts);
    }
}

if (!function_exists('amount_in_words')) {
    function amount_in_words($amount): string
    {
        $amount = round(abs((float) $amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        if ($paise === 100) {
            $rupees++;
            $paise = 0;
        }

        $words = number_to_indian_words($rupees);
        if ($paise > 0) {
            $words .= ' and ' . number_to_indian_words($paise) . ' Paise';
        }

        return $words;
    }
}
