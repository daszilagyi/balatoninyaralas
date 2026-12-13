<?php

namespace App\Http\Controllers;

use App\Landing\PlanDocument;
use App\Models\LandingSubmission;
use Illuminate\Http\Response;

/**
 * A vendég programterve PDF-ben, titkos linkről (a MailerLite levelében). Megnyitáskor
 * készül, így mindig a legfrissebb tervet mutatja; a lead törlésével a link is megszűnik.
 */
class PlanPdfController extends Controller
{
    public function __invoke(string $token): Response
    {
        $submission = LandingSubmission::query()->where('plan_token', $token)->firstOrFail();
        abort_unless($submission->hasPlan(), 404);

        return response(PlanDocument::pdf($submission), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.PlanDocument::filename($submission).'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
