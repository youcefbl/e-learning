<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/** Browsers report what the content security policy blocked (or would block, in "report" mode). */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = json_decode(mb_substr($request->getContent(), 0, 8192), true);
        $report = is_array($body['csp-report'] ?? null) ? $body['csp-report'] : [];

        if ($report) {
            $strip = fn ($url) => is_string($url) ? strtok($url, '?') : null; // signed links carry tokens
            Log::warning('csp-violation', [
                'directive' => $report['violated-directive'] ?? $report['effective-directive'] ?? null,
                'blocked' => $strip($report['blocked-uri'] ?? null),
                'page' => $strip($report['document-uri'] ?? null),
                'source' => $strip($report['source-file'] ?? null),
                'line' => $report['line-number'] ?? null,
            ]);
        }

        return response()->noContent();
    }
}
