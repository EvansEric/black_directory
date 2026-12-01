<?php

namespace App\Services;

use App\Models\Business;

class BusinessVCardGenerator
{
    public function generate(Business $business): string
    {
        $lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'N:;;;;',
            'FN:'.$this->escape($business->name),
            'ORG:'.$this->escape($business->name),
        ];

        if (filled($business->category)) {
            $lines[] = 'CATEGORIES:'.$this->escape($business->category);
        }

        if (filled($business->phone)) {
            $lines[] = 'TEL;TYPE=WORK,VOICE:'.$this->escape($business->phone);
        }

        $address = ['', '', (string) $business->streetAddress(), (string) $business->city, (string) $business->state, (string) $business->zip, ''];

        if (collect($address)->some(fn (string $part): bool => filled($part))) {
            $lines[] = 'ADR;TYPE=WORK:'.implode(';', array_map($this->escape(...), $address));
        }

        if ($website = $business->websiteLink()) {
            $lines[] = 'URL:'.$this->escape($website);
        }

        $lines[] = 'URL:'.route('businesses.show', $business);
        $lines[] = 'END:VCARD';

        return implode("\r\n", $lines)."\r\n";
    }

    private function escape(string $value): string
    {
        return str_replace(
            ['\\', "\r\n", "\r", "\n", ',', ';'],
            ['\\\\', '\\n', '\\n', '\\n', '\\,', '\\;'],
            $value
        );
    }
}
