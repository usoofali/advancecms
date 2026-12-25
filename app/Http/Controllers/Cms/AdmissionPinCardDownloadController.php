<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\AdmissionPin;
use App\Services\ActivityLogger;
use App\Services\AdmissionPinCardRenderer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AdmissionPinCardDownloadController extends Controller
{
    public function __invoke(AdmissionPin $pin, string $format, AdmissionPinCardRenderer $renderer): Response
    {
        if (! in_array($format, ['jpeg', 'pdf'], true)) {
            abort(404);
        }

        Gate::authorize('admission_pins.print');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $pin->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This admission PIN belongs to another institution.');
        }

        $safeSerial = (string) preg_replace('/[^A-Za-z0-9_-]/', '-', $pin->serial_number);

        ActivityLogger::log(
            action: 'downloaded',
            module: 'Admission PINs',
            description: "Downloaded single PIN card {$pin->serial_number} as ".strtoupper($format),
            subject: $pin,
            subjectLabel: $pin->serial_number,
            properties: [
                'pin_id' => $pin->id,
                'format' => $format,
            ],
            institutionId: (int) $pin->institution_id,
        );

        if ($format === 'pdf') {
            $bytes = $renderer->renderPdf($pin);

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$safeSerial}.pdf\"",
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $bytes = $renderer->renderJpeg($pin);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => "attachment; filename=\"{$safeSerial}.jpg\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
