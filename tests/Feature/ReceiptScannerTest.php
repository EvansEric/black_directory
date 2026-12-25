<?php

use App\Models\Business;
use App\Models\User;
use App\Services\ReceiptScanner;
use Illuminate\Http\UploadedFile;

function receiptImage(string $date): string
{
    $path = tempnam(sys_get_temp_dir(), 'receipt-test-');
    $image = imagecreatetruecolor(1400, 400);
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    imagefill($image, 0, 0, $white);
    $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    imagettftext($image, 32, 0, 40, 100, $black, $font, 'Verified Shop');
    imagettftext($image, 32, 0, 40, 200, $black, $font, 'Reference: SALE-123');
    imagettftext($image, 32, 0, 40, 300, $black, $font, 'Date: '.$date);
    imagepng($image, $path);
    imagedestroy($image);

    return $path;
}

function receiptPdf(): string
{
    $content = 'BT /F1 24 Tf 50 700 Td (Verified Shop) Tj 0 -45 Td (Reference: SALE-123) Tj 0 -45 Td (Date: 12/24/2026) Tj ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    $path = tempnam(sys_get_temp_dir(), 'receipt-test-');
    file_put_contents($path, $pdf);

    return $path;
}

it('scans receipt images and PDFs locally and requires matching business, reference and date', function () {
    if (! is_executable('/usr/bin/tesseract') || ! is_executable('/usr/bin/pdftoppm')) {
        $this->markTestSkipped('Receipt OCR tools are not installed.');
    }

    $image = receiptImage('12/24/2026');
    $invalidDate = receiptImage('99/99/2026');
    $pdf = receiptPdf();
    $jpeg = tempnam(sys_get_temp_dir(), 'receipt-test-');
    $jpegImage = imagecreatefrompng($image);
    imagejpeg($jpegImage, $jpeg, 95);
    imagedestroy($jpegImage);
    try {
        $scanner = app(ReceiptScanner::class);
        $upload = new UploadedFile($image, 'receipt.png', 'image/png', null, true);
        expect($scanner->matches($upload, 'Verified Shop', 'SALE-123'))->toBeTrue()
            ->and($scanner->matches($upload, 'Other Shop', 'SALE-123'))->toBeFalse()
            ->and($scanner->matches($upload, 'Verified Shop', 'SALE-456'))->toBeFalse()
            ->and($scanner->matches(new UploadedFile($invalidDate, 'receipt.png', 'image/png', null, true), 'Verified Shop', 'SALE-123'))->toBeFalse()
            ->and($scanner->matches(new UploadedFile($jpeg, 'receipt.jpg', 'image/jpeg', null, true), 'Verified Shop', 'SALE-123'))->toBeTrue()
            ->and($scanner->matches(new UploadedFile($pdf, 'receipt.pdf', 'application/pdf', null, true), 'Verified Shop', 'SALE-123'))->toBeTrue();
    } finally {
        unlink($image);
        unlink($invalidDate);
        unlink($jpeg);
        unlink($pdf);
    }
});

it('publishes a review after scanning a real receipt image', function () {
    if (! is_executable('/usr/bin/tesseract')) {
        $this->markTestSkipped('Receipt OCR tools are not installed.');
    }

    $business = Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Verified Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A local shop.',
        'is_verified' => true,
    ]);
    $path = receiptImage('12/24/2026');
    try {
        $this->actingAs(User::factory()->create())->post(route('reviews.verify', $business), [
            'transaction_reference' => 'SALE-123',
            'evidence' => new UploadedFile($path, 'receipt.png', 'image/png', null, true),
            'rating' => 4,
            'comment' => 'Friendly service and a good experience.',
        ])->assertSessionHasNoErrors();

        $this->get(route('reviews.index', $business))
            ->assertSee('Friendly service and a good experience.')
            ->assertSee('Receipt-checked');
    } finally {
        unlink($path);
    }
});
