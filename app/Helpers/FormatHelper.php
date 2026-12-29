<?php

if (! function_exists('formatQuantity')) {

    /**
     * Format quantities for display.
     *
     * Examples:
     * 50.000  -> 50
     * 20.500  -> 20.5
     * 12.250  -> 12.25
     * 0.125   -> 0.125
     */

    function formatQuantity($value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return rtrim(
            rtrim(number_format((float) $value, 3, '.', ''), '0'),
            '.'
        );
    }
}

if (! function_exists('formatDate')) {

    /**
     * Format a date for display, e.g. 29 Dec 2026.
     */
    function formatDate($value): string
    {
        return $value
            ? \Illuminate\Support\Carbon::parse($value)->format('d M Y')
            : '-';
    }
}
