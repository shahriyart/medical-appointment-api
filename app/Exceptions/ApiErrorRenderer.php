<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * قالب یکدست خطا برای api/*:  {"message": "...", "code": "...", "errors": {...}}
 * (errors فقط برای خطای اعتبارسنجی)
 */
final class ApiErrorRenderer
{
    private const HTTP = [
        403 => ['FORBIDDEN', 'اجازه‌ی دسترسی به این مورد را ندارید.'],
        404 => ['NOT_FOUND', 'مورد درخواستی پیدا نشد.'],
        405 => ['METHOD_NOT_ALLOWED', 'متد درخواست مجاز نیست.'],
        429 => ['TOO_MANY_REQUESTS', 'تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.'],
    ];

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') || $e instanceof HttpResponseException) {
            return null; // رفتار پیش‌فرض لاراول
        }

        if ($e instanceof BookingException) {
            return self::json($e->status, $e->errorCode, $e->getMessage());
        }

        if ($e instanceof ValidationException) {
            return self::json($e->status, 'VALIDATION_FAILED', 'داده‌های ورودی معتبر نیستند.', $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return self::json(401, 'UNAUTHENTICATED', 'ابتدا وارد حساب شوید.');
        }

        if ($e instanceof HttpExceptionInterface) {
            [$code, $message] = self::HTTP[$e->getStatusCode()] ?? ['HTTP_ERROR', 'درخواست انجام نشد.'];

            return self::json($e->getStatusCode(), $code, $message)->withHeaders($e->getHeaders());
        }

        // در حالت debug صفحه‌ی خطای کامل لاراول مفیدتر است
        return config('app.debug') ? null : self::json(500, 'SERVER_ERROR', 'خطای داخلی سرور.');
    }

    private static function json(int $status, string $code, string $message, ?array $errors = null): JsonResponse
    {
        $body = ['message' => $message, 'code' => $code];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, [], JSON_UNESCAPED_UNICODE);
    }
}
