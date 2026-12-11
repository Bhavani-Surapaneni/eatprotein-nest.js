<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Rate limit for the public calculators (no login, only the shared app key):
 * POST nutrition/protein-calculator and POST nutrition/targets. Limits come from
 * Config\Nutrition (publicRateLimit per publicRateWindowSeconds, per IP address),
 * kept in the cache with CodeIgniter's Throttler. Over the limit: 429 in the
 * nutrition reply shape, with Retry-After.
 */
class PublicRateLimit implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        // Browser preflights are answered by BaseController; never count them.
        if (strtoupper($request->getMethod()) === 'OPTIONS') return null;

        $config = config('Nutrition');
        $capacity = max(1, (int) $config->publicRateLimit);
        $seconds = max(1, (int) $config->publicRateWindowSeconds);
        $throttler = Services::throttler();
        // md5: cache keys cannot hold the ':' of IPv6 addresses.
        if ($throttler->check('nutrition-public-' . md5($request->getIPAddress()), $capacity, $seconds)) return null;

        $retryAfter = max(1, (int) $throttler->getTokenTime());
        return Services::response()
            ->setStatusCode(429)
            ->setHeader('Retry-After', (string) $retryAfter)
            ->setHeader('Access-Control-Allow-Origin', '*')
            ->setContentType('application/json')
            ->setBody(json_encode([
                'status' => false,
                'statusCode' => 429,
                'responseCode' => 429,
                'result' => ['retryAfterSeconds' => $retryAfter],
                'message' => "Too many requests; try again in $retryAfter seconds",
                'errorCode' => 'RATE_LIMITED',
                'errors' => null,
            ]));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
