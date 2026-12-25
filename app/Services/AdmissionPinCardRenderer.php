<?php

namespace App\Services;

use App\Models\AdmissionPin;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\Storage;

class AdmissionPinCardRenderer
{
    private const WIDTH = 1200;

    private const HEIGHT = 700;

    /**
     * Render a high-resolution (1200x700) JPEG voucher card for a single Admission PIN.
     */
    public function renderJpeg(AdmissionPin $pin): string
    {
        $pin->loadMissing(['batch.institution', 'batch.academicSession', 'batch.applicationForm', 'institution']);

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($image === false) {
            throw new \RuntimeException('Failed to initialize GD image canvas.');
        }

        imagealphablending($image, true);
        imagesavealpha($image, false);

        // Palette
        $white = imagecolorallocate($image, 255, 255, 255);
        $navy = imagecolorallocate($image, 15, 23, 42);
        $gold = imagecolorallocate($image, 234, 179, 8);
        $slate900 = imagecolorallocate($image, 15, 23, 42);
        $slate700 = imagecolorallocate($image, 51, 65, 85);
        $slate500 = imagecolorallocate($image, 100, 116, 139);
        $slate300 = imagecolorallocate($image, 203, 213, 225);
        $slate200 = imagecolorallocate($image, 226, 232, 240);
        $slate100 = imagecolorallocate($image, 248, 250, 252);
        $headerSub = imagecolorallocate($image, 203, 213, 225);
        $redWatermark = imagecolorallocatealpha($image, 220, 38, 38, 92);

        $fontRegular = $this->resolveFontPath([
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        ]);
        $fontBold = $this->resolveFontPath([
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        ]) ?? $fontRegular;
        $fontMonoBold = $this->resolveFontPath([
            '/usr/share/fonts/truetype/dejavu/DejaVuSansMono-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSansMono-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationMono-Bold.ttf',
        ]) ?? $fontBold;

        // White background + outer card border
        imagefilledrectangle($image, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $white);
        imagerectangle($image, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $slate300);
        imagerectangle($image, 1, 1, self::WIDTH - 2, self::HEIGHT - 2, $slate300);

        // Top header band + gold accent bar
        imagefilledrectangle($image, 0, 0, self::WIDTH - 1, 168, $navy);
        imagefilledrectangle($image, 0, 168, self::WIDTH - 1, 178, $gold);

        $institution = $pin->batch?->institution ?? $pin->institution;
        $institutionName = strtoupper((string) ($institution?->name ?: config('app.name')));

        // Institution Logo (left of header)
        $textStartX = 48;
        if ($institution?->logo_path) {
            $logoPath = Storage::disk('public')->path($institution->logo_path);
            if (is_file($logoPath)) {
                $logo = $this->loadLogoImage($logoPath);
                if ($logo !== null) {
                    imagefilledrectangle($image, 44, 30, 152, 138, $white);
                    imagerectangle($image, 44, 30, 152, 138, $slate200);

                    $lw = imagesx($logo);
                    $lh = imagesy($logo);
                    $scale = min(94 / max(1, $lw), 94 / max(1, $lh));
                    $dstW = (int) round($lw * $scale);
                    $dstH = (int) round($lh * $scale);
                    $dstX = 44 + (int) round((108 - $dstW) / 2);
                    $dstY = 30 + (int) round((108 - $dstH) / 2);

                    imagecopyresampled($image, $logo, $dstX, $dstY, 0, 0, $dstW, $dstH, $lw, $lh);
                    imagedestroy($logo);
                    $textStartX = 176;
                }
            }
        }

        // Header institution name (wrapped up to 2 lines) & subtitle
        $maxHeaderWidth = self::WIDTH - $textStartX - 280;
        $nameLines = $this->wrapText($institutionName, 22, $fontBold, $maxHeaderWidth, 2);
        $headerY = count($nameLines) > 1 ? 66 : 84;
        foreach ($nameLines as $line) {
            $this->drawText($image, 22, $textStartX, $headerY, $white, $fontBold, $line);
            $headerY += 34;
        }
        $this->drawText($image, 13, $textStartX, count($nameLines) > 1 ? 142 : 124, $headerSub, $fontRegular, 'ADMISSION APPLICATION PIN CARD');

        // Serial number pill (top right of header)
        imagefilledrectangle($image, self::WIDTH - 264, 52, self::WIDTH - 40, 114, imagecolorallocate($image, 30, 41, 59));
        imagerectangle($image, self::WIDTH - 264, 52, self::WIDTH - 40, 114, imagecolorallocate($image, 71, 85, 105));
        $this->drawCenteredText($image, 10, self::WIDTH - 264, self::WIDTH - 40, 74, $headerSub, $fontRegular, 'SERIAL NUMBER');
        $this->drawCenteredText($image, 13, self::WIDTH - 264, self::WIDTH - 40, 100, $gold, $fontMonoBold, $pin->serial_number);

        // Left body column (x: 48 .. 820)
        // Highlighted PIN Box
        imagefilledrectangle($image, 48, 214, 824, 344, $slate100);
        imagerectangle($image, 48, 214, 824, 344, $slate300);
        imagerectangle($image, 49, 215, 823, 343, $slate300);

        $this->drawCenteredText($image, 12, 48, 824, 248, $slate500, $fontBold, 'APPLICATION PIN');
        $formattedPin = $pin->formattedPin();
        $pinFontSize = strlen($formattedPin) > 18 ? 26 : 32;
        $this->drawCenteredText($image, $pinFontSize, 48, 824, 310, $slate900, $fontMonoBold, $formattedPin);

        // Validity, Session, Expiry & Instructions
        $validityLabel = $pin->batch?->applicationForm?->name ?? 'General - Any Active Form';
        if ($pin->batch?->academicSession) {
            $validityLabel .= ' ('.$pin->batch->academicSession->name.')';
        }

        $infoY = 392;
        $this->drawText($image, 13, 48, $infoY, $slate500, $fontBold, 'VALIDITY:');
        $this->drawText($image, 14, 160, $infoY, $slate900, $fontRegular, $this->truncateText($validityLabel, 54));

        if ($pin->expires_at) {
            $infoY += 34;
            $this->drawText($image, 13, 48, $infoY, $slate500, $fontBold, 'EXPIRES:');
            $this->drawText($image, 14, 160, $infoY, $slate900, $fontRegular, $pin->expires_at->format('M j, Y'));
        }

        $applyUrl = route('apply', ['institution' => $pin->institution_id]);
        $pinQrUrl = route('apply', [
            'institution' => $pin->institution_id,
            'mode' => 'pin',
            'pin' => $formattedPin,
        ]);

        $infoY += 44;
        $this->drawText($image, 13, 48, $infoY, $slate900, $fontBold, 'HOW TO APPLY:');
        $infoY += 28;
        $instructions = "Scan the QR code on the right to auto-fill this PIN, or visit {$applyUrl} and choose \"Use Admission PIN\".";
        foreach ($this->wrapText($instructions, 13, $fontRegular, 770, 3) as $line) {
            $this->drawText($image, 13, 48, $infoY, $slate700, $fontRegular, $line);
            $infoY += 26;
        }

        // Right column: Crisp offline QR code box (x: 868 .. 1152)
        imagefilledrectangle($image, 868, 214, 1152, 536, $slate100);
        imagerectangle($image, 868, 214, 1152, 536, $slate200);
        $this->drawQrCode($image, $pinQrUrl, 890, 236, 240, $navy, $white);
        $this->drawCenteredText($image, 12, 868, 1152, 514, $slate700, $fontBold, 'SCAN TO APPLY');

        // Footer strip
        imagefilledrectangle($image, 0, self::HEIGHT - 64, self::WIDTH - 1, self::HEIGHT - 1, $slate100);
        imageline($image, 0, self::HEIGHT - 64, self::WIDTH - 1, self::HEIGHT - 64, $slate200);
        $this->drawCenteredText(
            $image,
            11,
            40,
            self::WIDTH - 40,
            self::HEIGHT - 27,
            $slate500,
            $fontRegular,
            'Designed & Developed by Yum IT Solutions Limited  |  https://yumitsolutions.com',
        );

        // Watermark if USED / VOIDED / EXPIRED
        $effectiveStatus = $pin->effectiveStatus();
        if ($effectiveStatus !== AdmissionPin::STATUS_ACTIVE) {
            $watermark = strtoupper($effectiveStatus);
            if ($fontBold !== null) {
                imagettftext($image, 78, 18, 360, 470, $redWatermark, $fontBold, $watermark);
            } else {
                imagestring($image, 5, 520, 340, $watermark, $redWatermark);
            }
        }

        ob_start();
        imagejpeg($image, null, 92);
        $jpegBytes = (string) ob_get_clean();
        imagedestroy($image);

        return $jpegBytes;
    }

    /**
     * Render a single card-sized (4.0" x 2.33" at 300 DPI) PDF 1.4 wrapping the high-res JPEG card.
     */
    public function renderPdf(AdmissionPin $pin): string
    {
        $jpegBytes = $this->renderJpeg($pin);
        $jpegLen = strlen($jpegBytes);

        // 1200x700 px at 300 DPI -> 288pt x 168pt (4.0" x 2.33")
        $pageW = 288;
        $pageH = 168;

        $contentStream = sprintf("q\n%d 0 0 %d 0 0 cm\n/Im0 Do\nQ\n", $pageW, $pageH);
        $contentLen = strlen($contentStream);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>',
                $pageW,
                $pageH,
            ),
            4 => sprintf(
                "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                self::WIDTH,
                self::HEIGHT,
                $jpegLen,
                $jpegBytes,
            ),
            5 => sprintf(
                "<< /Length %d >>\nstream\n%s\nendstream",
                $contentLen,
                $contentStream,
            ),
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private function drawQrCode(\GdImage $image, string $content, int $x, int $y, int $size, int $darkColor, int $lightColor): void
    {
        $qrCode = Encoder::encode($content, ErrorCorrectionLevel::M());
        $matrix = $qrCode->getMatrix();
        $matrixSize = $matrix->getWidth();

        imagefilledrectangle($image, $x, $y, $x + $size, $y + $size, $lightColor);

        $quietZone = 10;
        $usable = $size - ($quietZone * 2);
        $moduleSize = $usable / max(1, $matrixSize);

        for ($row = 0; $row < $matrixSize; $row++) {
            for ($col = 0; $col < $matrixSize; $col++) {
                if ($matrix->get($col, $row) === 1) {
                    $x1 = (int) floor($x + $quietZone + ($col * $moduleSize));
                    $y1 = (int) floor($y + $quietZone + ($row * $moduleSize));
                    $x2 = (int) ceil($x + $quietZone + (($col + 1) * $moduleSize)) - 1;
                    $y2 = (int) ceil($y + $quietZone + (($row + 1) * $moduleSize)) - 1;
                    imagefilledrectangle($image, $x1, $y1, max($x1, $x2), max($y1, $y2), $darkColor);
                }
            }
        }
    }

    private function loadLogoImage(string $path): ?\GdImage
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            return null;
        }

        $img = @imagecreatefromstring($data);

        return $img instanceof \GdImage ? $img : null;
    }

    /**
     * @param  array<int, string>  $candidates
     */
    private function resolveFontPath(array $candidates): ?string
    {
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function drawText(\GdImage $image, float $size, int $x, int $y, int $color, ?string $fontPath, string $text): void
    {
        if ($fontPath !== null && function_exists('imagettftext')) {
            imagettftext($image, $size, 0, $x, $y, $color, $fontPath, $text);

            return;
        }

        imagestring($image, 5, $x, max(0, $y - 14), $text, $color);
    }

    private function drawCenteredText(\GdImage $image, float $size, int $left, int $right, int $y, int $color, ?string $fontPath, string $text): void
    {
        $boxWidth = $right - $left;

        if ($fontPath !== null && function_exists('imagettfbbox')) {
            $bbox = imagettfbbox($size, 0, $fontPath, $text);
            $textWidth = $bbox ? abs($bbox[4] - $bbox[0]) : 0;
            $x = $left + (int) round(($boxWidth - $textWidth) / 2);
            imagettftext($image, $size, 0, max($left, $x), $y, $color, $fontPath, $text);

            return;
        }

        $textWidth = strlen($text) * imagefontwidth(5);
        $x = $left + (int) round(($boxWidth - $textWidth) / 2);
        imagestring($image, 5, max($left, $x), max(0, $y - 14), $text, $color);
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, float $size, ?string $fontPath, int $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";
            $width = $this->measureTextWidth($candidate, $size, $fontPath);

            if ($width <= $maxWidth || $current === '') {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
                if (count($lines) >= $maxLines - 1) {
                    break;
                }
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return array_slice($lines, 0, $maxLines);
    }

    private function measureTextWidth(string $text, float $size, ?string $fontPath): int
    {
        if ($fontPath !== null && function_exists('imagettfbbox')) {
            $bbox = imagettfbbox($size, 0, $fontPath, $text);

            return $bbox ? (int) abs($bbox[4] - $bbox[0]) : 0;
        }

        return strlen($text) * imagefontwidth(5);
    }

    private function truncateText(string $text, int $maxChars): string
    {
        return mb_strlen($text) > $maxChars
            ? mb_substr($text, 0, $maxChars - 3).'...'
            : $text;
    }
}
