<?php

namespace App\Services;

use App\Contracts\PatternSms;
use App\Contracts\SmsSender;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IpPanelSms implements PatternSms, SmsSender
{
    public function sendOtp(string $mobileE164, string $code): bool
    {
        $c = config('services.ippanel');

        if (blank($c['api_key'] ?? null) || blank($c['from'] ?? null) || blank($c['otp_pattern'] ?? null)) {
            Log::error('IPPanel config is incomplete');

            return false;
        }

        try {
            $response = Http::baseUrl($c['base_url'])
                ->withHeaders(['Authorization' => $c['api_key']])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post('api/send', [
                    'sending_type' => 'pattern',
                    'from_number' => $c['from'],
                    'code' => $c['otp_pattern'],
                    'recipients' => [$mobileE164],
                    'params' => $this->params($c, $code),
                ]);
        } catch (ConnectionException) {
            Log::warning('IPPanel unreachable');

            return false;
        }

        $ok = $response->successful() && $response->json('meta.status') === true;

        if (! $ok) {
            // کد OTP، شماره و کلید API لاگ نمی‌شوند
            Log::warning('IPPanel send failed', [
                'http' => $response->status(),
                'message_code' => $response->json('meta.message_code'),
            ]);
        }

        return $ok;
    }

    public function sendPattern(string $mobileE164, string $patternCode, array $params): bool
    {
        $c = config('services.ippanel');

        if (blank($c['api_key'] ?? null) || blank($c['from'] ?? null) || blank($patternCode)) {
            Log::error('IPPanel config is incomplete');

            return false;
        }

        try {
            $response = Http::baseUrl($c['base_url'])
                ->withHeaders(['Authorization' => $c['api_key']])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post('api/send', [
                    'sending_type' => 'pattern',
                    'from_number' => $c['from'],
                    'code' => $patternCode,
                    'recipients' => [$mobileE164],
                    'params' => $params,
                ]);
        } catch (ConnectionException) {
            Log::warning('IPPanel unreachable');

            return false;
        }

        $ok = $response->successful() && $response->json('meta.status') === true;

        if (! $ok) {
            // شماره و پارامترها (نام پزشک و زمان نوبت) لاگ نمی‌شوند
            Log::warning('IPPanel pattern send failed', [
                'http' => $response->status(),
                'message_code' => $response->json('meta.message_code'),
            ]);
        }

        return $ok;
    }

    private function params(array $c, string $code): array
    {
        $params = [$c['otp_param'] => $code];

        if (filled($c['otp_name_param'] ?? null)) {
            $params[$c['otp_name_param']] = $c['otp_name_value'];
        }

    return $params;
    }
}
