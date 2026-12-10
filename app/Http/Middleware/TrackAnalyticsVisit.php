<?php

namespace App\Http\Middleware;

use App\Models\AnalyticsVisit;
use App\Models\Community;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackAnalyticsVisit
{
    /**
     * Paths that should not be counted as user-facing page traffic.
     *
     * @var list<string>
     */
    private const IGNORED_PREFIXES = [
        'livewire/',
        'up',
        'secure-stream/',
        'admin/',
        'webhooks/',
    ];

    /**
     * Suffixes for binary/asset/polling endpoints excluded from page traffic.
     *
     * @var list<string>
     */
    private const IGNORED_SEGMENTS = [
        '/manage/analytics',
        '/cover',
        '/avatar',
        '/image',
        '/social-media/',
        '/lesson-images/',
        '/link-preview',
        '/status',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldTrack($request, $response)) {
            $this->recordVisit($request);
        }

        return $response;
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($response->getStatusCode() >= 400) {
            return false;
        }

        if ($request->expectsJson() || $request->ajax() || $request->hasHeader('X-Livewire')) {
            return false;
        }

        $path = ltrim($request->path(), '/');

        foreach (self::IGNORED_PREFIXES as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return false;
            }
        }

        $leadingPath = '/'.$path;
        foreach (self::IGNORED_SEGMENTS as $segment) {
            if (str_contains($leadingPath, $segment)) {
                return false;
            }
        }

        return true;
    }

    private function recordVisit(Request $request): void
    {
        try {
            $routeCommunity = $request->route('community');
            $communityId = ($routeCommunity instanceof Community && $routeCommunity->exists)
                ? (int) $routeCommunity->id
                : null;

            [$referrerType, $referrerHost] = $this->classifyReferrer(
                $request->headers->get('referer'),
                $request->getHost()
            );

            $sanitizedPath = '/'.ltrim($request->path(), '/');
            if (strlen($sanitizedPath) > 255) {
                $sanitizedPath = substr($sanitizedPath, 0, 255);
            }

            $userId = $request->user()?->getAuthIdentifier();

            DB::table('analytics_visits')->insert([
                'community_id' => $communityId,
                'user_id' => is_numeric($userId) ? (int) $userId : null,
                'path' => $sanitizedPath,
                'referrer_type' => $referrerType,
                'referrer_host' => $referrerHost,
                'visited_at' => now('UTC')->format('Y-m-d H:i:s'),
            ]);
        } catch (Throwable) {
            // Analytics logging must never interrupt page delivery.
        }
    }

    /**
     * Normalize the HTTP Referer header into a safe referrer type and host.
     *
     * @return array{0: string, 1: string|null}
     */
    public function classifyReferrer(?string $referer, ?string $currentHost): array
    {
        if (! is_string($referer) || trim($referer) === '') {
            return [AnalyticsVisit::REFERRER_DIRECT, null];
        }

        $parsedHost = parse_url(trim($referer), PHP_URL_HOST);
        if (! is_string($parsedHost) || $parsedHost === '') {
            return [AnalyticsVisit::REFERRER_DIRECT, null];
        }

        $normalizedRef = $this->normalizeHost($parsedHost);
        if ($normalizedRef === null) {
            return [AnalyticsVisit::REFERRER_DIRECT, null];
        }

        $normalizedCurrent = $currentHost !== null ? $this->normalizeHost($currentHost) : null;
        if ($normalizedCurrent !== null && $normalizedRef === $normalizedCurrent) {
            return [AnalyticsVisit::REFERRER_INTERNAL, null];
        }

        return [AnalyticsVisit::REFERRER_EXTERNAL, $normalizedRef];
    }

    private function normalizeHost(string $host): ?string
    {
        $host = strtolower(trim($host));
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        if ($host === '' || strlen($host) > 191 || ! preg_match('/^[a-z0-9.-]+$/', $host)) {
            return null;
        }

        return $host;
    }
}
