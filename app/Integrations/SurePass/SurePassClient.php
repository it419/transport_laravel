<?php

namespace App\Integrations\SurePass;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of CI3 ApiModel::getPanAdharData: SurePass's PAN lookup and PAN–Aadhaar link check, now called from the server
 * (Vendor decision VN1; CI3 called it from the browser and saved what the browser sent back). Paid per call: callers
 * rate limit it. The key is SUREPASS_TOKEN in .env (php artisan legacy:surepass-key --from-legacy).
 */
final class SurePassClient
{
    private const PAN = 'https://kyc-api.surepass.io/api/v1/pan/pan';

    private const LINK = 'https://kyc-api.surepass.io/api/v1/pan/pan-aadhaar-check';

    public function __construct(private readonly ?string $token) {}

    public function checkPan(string $pan): PanCheck
    {
        if ($this->token === null || trim($this->token) === '') {
            return new PanCheck(false, null, null, 'The PAN check is not set up on this server (SUREPASS_TOKEN).');
        }

        $unreachable = new PanCheck(false, null, null, 'The PAN check service could not be reached. Try again later.');
        $answers = [];
        foreach (['pan' => self::PAN, 'pan_aadhaar_check' => self::LINK] as $key => $url) {
            try {
                $reply = Http::timeout(20)->acceptJson()->withToken($this->token)->post($url, ['id_number' => $pan]);
            } catch (Throwable $e) {
                Log::warning('SurePass PAN check failed', ['error' => $e::class]);

                return $unreachable;
            }
            // An expired key (401/403), too many calls (429) or a server error is not an answer about the PAN (review).
            if (in_array($reply->status(), [401, 403, 429], true) || $reply->serverError() || ! is_array($reply->json())) {
                Log::warning('SurePass PAN check failed', ['status' => $reply->status()]);

                return $unreachable;
            }
            $answers[$key] = $reply->json();
            if ($key === 'pan' && ! ($answers['pan']['success'] ?? false)) {
                $answers['pan_aadhaar_check'] = ['success' => false, 'message' => 'Not asked: the PAN was not found.'];
                break; // a paid call saved: an unknown PAN cannot be linked
            }
        }
        $response = (string) json_encode([
            'pan' => ($answers['pan']['success'] ?? false) ? $answers['pan'] : ['error' => $answers['pan']],
            'pan_aadhaar_check' => ($answers['pan_aadhaar_check']['success'] ?? false) ? $answers['pan_aadhaar_check'] : ['error' => $answers['pan_aadhaar_check']],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (! ($answers['pan']['success'] ?? false)) {
            return new PanCheck(false, null, null, (string) ($answers['pan']['message'] ?? 'The PAN was not found.'), $response);
        }
        $name = isset($answers['pan']['data']['full_name']) ? trim((string) $answers['pan']['data']['full_name']) : null;
        $category = isset($answers['pan']['data']['category']) ? trim((string) $answers['pan']['data']['category']) : null;
        if (! ($answers['pan_aadhaar_check']['success'] ?? false) || ! ($answers['pan_aadhaar_check']['data']['linking_status'] ?? false)) {
            return new PanCheck(false, $name, $category, 'The PAN is not linked with Aadhaar; it must be linked to be verified.', $response);
        }

        return new PanCheck(true, $name, $category, 'PAN verified: '.$name.'.', $response);
    }
}
