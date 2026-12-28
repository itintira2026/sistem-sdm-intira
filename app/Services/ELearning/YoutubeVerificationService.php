<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningModule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class YoutubeVerificationService
{
    private const ALLOWED_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'youtu.be',
        'www.youtu.be',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com',
    ];

    public function extractVideoId(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $trimmed = trim($url);
        $parts = @parse_url($trimmed);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) $parts['host']);
        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        if ($host === 'youtu.be' || $host === 'www.youtu.be') {
            if (preg_match('~^/([A-Za-z0-9_-]{2,15})~', $path, $m) === 1) {
                return $m[1];
            }

            return null;
        }

        if (! empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
            if (! empty($query['v']) && preg_match('/^[A-Za-z0-9_-]{2,15}$/', (string) $query['v']) === 1) {
                return (string) $query['v'];
            }
        }

        if (preg_match('~^/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{2,15})~', $path, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * Call YouTube's public oEmbed endpoint (no API key required) with strict SSRF host validation.
     *
     * @return array{status: 'ok'|'blocked'|'timeout', video_id: ?string, title?: string, thumbnail_url?: ?string, embed_url?: string, message?: string, http_status?: int}
     */
    public function verifyUrl(?string $url, int $timeoutSeconds = 5): array
    {
        $videoId = $this->extractVideoId($url);
        if ($videoId === null) {
            return [
                'status' => 'blocked',
                'video_id' => null,
                'message' => 'URL bukan link YouTube yang valid (gunakan tautan youtube.com, youtu.be, atau youtube.com/shorts).',
            ];
        }

        $canonicalUrl = 'https://www.youtube.com/watch?v='.$videoId;
        $embedUrl = 'https://www.youtube-nocookie.com/embed/'.$videoId;

        try {
            $response = Http::timeout($timeoutSeconds)
                ->acceptJson()
                ->get('https://www.youtube.com/oembed', [
                    'url' => $canonicalUrl,
                    'format' => 'json',
                ]);
        } catch (ConnectionException $e) {
            return [
                'status' => 'timeout',
                'video_id' => $videoId,
                'embed_url' => $embedUrl,
                'message' => 'Koneksi ke YouTube lambat atau terputus. Isi durasi secara manual untuk melanjutkan.',
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'timeout',
                'video_id' => $videoId,
                'embed_url' => $embedUrl,
                'message' => 'Gagal menghubungi YouTube. Isi durasi secara manual untuk melanjutkan.',
            ];
        }

        if ($response->status() === 200) {
            $data = $response->json();

            return [
                'status' => 'ok',
                'video_id' => $videoId,
                'title' => is_array($data) ? (string) ($data['title'] ?? 'Video YouTube') : 'Video YouTube',
                'thumbnail_url' => is_array($data) ? ($data['thumbnail_url'] ?? null) : null,
                'embed_url' => $embedUrl,
            ];
        }

        if (in_array($response->status(), [401, 403, 404], true) || ($response->status() >= 400 && $response->status() < 500)) {
            return [
                'status' => 'blocked',
                'video_id' => $videoId,
                'http_status' => $response->status(),
                'message' => "Video tidak bisa diputar (Pribadi / dihapus / embed dimatikan). Ubah ke 'Tidak Publik (Unlisted)' dan aktifkan 'Izinkan penyematan', lalu cek ulang.",
            ];
        }

        return [
            'status' => 'timeout',
            'video_id' => $videoId,
            'embed_url' => $embedUrl,
            'http_status' => $response->status(),
            'message' => 'Layanan YouTube sedang sibuk. Isi durasi secara manual untuk melanjutkan.',
        ];
    }

    /**
     * Fast pre-flight check for a collection of modules before assignment or course publish.
     *
     * @param iterable<ELearningModule> $modules
     * @return array{blocked: list<ELearningModule>, timeouts: list<ELearningModule>}
     */
    public function preFlightCheckModules(iterable $modules, int $timeoutSeconds = 4): array
    {
        $blocked = [];
        $timeouts = [];

        foreach ($modules as $module) {
            if (! $module instanceof ELearningModule || $module->content_type !== 'youtube') {
                continue;
            }

            $result = $this->verifyUrl($module->content_url, $timeoutSeconds);
            if ($result['status'] === 'blocked') {
                $blocked[] = $module;
            } elseif ($result['status'] === 'timeout') {
                $timeouts[] = $module;
            }
        }

        return compact('blocked', 'timeouts');
    }
}
