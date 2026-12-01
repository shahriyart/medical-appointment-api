<?php

use App\Services\IpPanelSms;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.ippanel' => [
        'base_url' => 'https://edge.ippanel.com/v1',
        'api_key' => 'test-key',
        'from' => '+983000505',
        'otp_pattern' => 'pattern-1',
        'otp_param' => 'code',
    ]]);
});

it('sends the pattern request', function () {
    Http::fake(['edge.ippanel.com/*' => Http::response(['meta' => ['status' => true]])]);

    expect(app(IpPanelSms::class)->sendOtp('+989123456789', '123456'))->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === 'https://edge.ippanel.com/v1/api/send'
        && $request->hasHeader('Authorization', 'test-key')
        && $request['sending_type'] === 'pattern'
        && $request['code'] === 'pattern-1'
        && $request['recipients'] === ['+989123456789']
        && $request['params'] === ['code' => '123456']);
});

it('returns false when the provider rejects', function () {
    Http::fake(['*' => Http::response(['meta' => ['status' => false]], 200)]);

    expect(app(IpPanelSms::class)->sendOtp('+989123456789', '123456'))->toBeFalse();
});

it('returns false when the provider is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect(app(IpPanelSms::class)->sendOtp('+989123456789', '123456'))->toBeFalse();
});

it('adds the fixed name variable when the pattern needs it', function () {
    config([
        'services.ippanel.otp_param' => 'verification-code',
        'services.ippanel.otp_name_param' => 'name',
        'services.ippanel.otp_name_value' => 'کاربر گرامی',
    ]);
    Http::fake(['*' => Http::response(['meta' => ['status' => true]])]);

    app(IpPanelSms::class)->sendOtp('+989123456789', '123456');

    Http::assertSent(fn ($request) => $request['params'] === [
        'verification-code' => '123456',
        'name' => 'کاربر گرامی',
    ]);
});
