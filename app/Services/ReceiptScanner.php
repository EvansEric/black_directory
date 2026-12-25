<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class ReceiptScanner
{
    public function matches(UploadedFile $file, string $businessName, string $reference): bool
    {
        $path = $file->getRealPath();
        $temporaryDirectory = null;

        if ($path === false || ! is_executable('/usr/bin/tesseract')) {
            throw new RuntimeException('Receipt scanning is unavailable.');
        }

        try {
            if ($file->getMimeType() === 'application/pdf') {
                if (! is_executable('/usr/bin/pdftoppm')) {
                    throw new RuntimeException('PDF receipt scanning is unavailable.');
                }
                $temporaryDirectory = sys_get_temp_dir().'/receipt-'.bin2hex(random_bytes(16));
                if (! mkdir($temporaryDirectory, 0700)) {
                    throw new RuntimeException('Unable to allocate temporary receipt storage.');
                }

                $conversion = new Process(['/usr/bin/pdftoppm', '-f', '1', '-l', '1', '-singlefile', '-scale-to', '2500', '-png', $path, $temporaryDirectory.'/page']);
                $conversion->setTimeout(20);
                $conversion->run();
                if (! $conversion->isSuccessful()) {
                    return false;
                }
                $path = $temporaryDirectory.'/page.png';
            }

            $dimensions = @getimagesize($path);
            if ($dimensions === false || $dimensions[0] * $dimensions[1] > 20000000) {
                return false;
            }

            $ocr = new Process(['/usr/bin/tesseract', $path, 'stdout', '-l', 'eng'], null, ['OMP_THREAD_LIMIT' => '1']);
            $ocr->setTimeout(20);
            $ocr->mustRun();
            $text = $ocr->getOutput();

            return $this->contains($text, $businessName)
                && $this->contains($text, $reference)
                && $this->hasDate($text);
        } finally {
            if ($temporaryDirectory !== null && is_dir($temporaryDirectory)) {
                if (is_file($temporaryDirectory.'/page.png')) {
                    unlink($temporaryDirectory.'/page.png');
                }
                rmdir($temporaryDirectory);
            }
        }
    }

    private function contains(string $text, string $value): bool
    {
        $normalize = static fn (string $input): string => trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($input))));
        $needle = $normalize($value);

        return $needle !== '' && str_contains(' '.$normalize($text).' ', ' '.$needle.' ');
    }

    private function hasDate(string $text): bool
    {
        preg_match_all('/\b(\d{1,4})[\/.\-](\d{1,2})[\/.\-](\d{1,4})\b/', $text, $dates, PREG_SET_ORDER);
        foreach ($dates as $date) {
            if (strlen($date[1]) === 4 && checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                return true;
            }
            if (strlen($date[3]) === 4 && (checkdate((int) $date[1], (int) $date[2], (int) $date[3]) || checkdate((int) $date[2], (int) $date[1], (int) $date[3]))) {
                return true;
            }
        }

        preg_match_all('/\b(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:tember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\s+(\d{1,2}),?\s+(\d{4})\b/i', $text, $dates, PREG_SET_ORDER);
        $months = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
        foreach ($dates as $date) {
            $month = array_search(strtolower(substr($date[1], 0, 3)), $months, true);
            if ($month !== false && checkdate($month + 1, (int) $date[2], (int) $date[3])) {
                return true;
            }
        }

        return false;
    }
}
