<?php

function getDefaultLiveTvChannels(): array
{
    return [
        [
            'id' => 'demo-news',
            'slug' => 'demo-news',
            'name' => 'Demo News',
            'category' => 'News',
            'language' => 'English',
            'quality' => 'HD',
            'description' => 'Sample HLS stream for testing the player layout and playback.',
            'stream_url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
            'logo_url' => 'logo.png',
            'accent' => '#1f7ae0',
            'status' => 'active',
        ],
        [
            'id' => 'demo-sports',
            'slug' => 'demo-sports',
            'name' => 'Demo Sports',
            'category' => 'Sports',
            'language' => 'English',
            'quality' => 'HD',
            'description' => 'Another sample stream slot that you can replace with your real channel URL.',
            'stream_url' => 'https://test-streams.mux.dev/test_001/stream.m3u8',
            'logo_url' => 'logo.png',
            'accent' => '#20a36c',
            'status' => 'active',
        ],
        [
            'id' => 'demo-movies',
            'slug' => 'demo-movies',
            'name' => 'Demo Movies',
            'category' => 'Movies',
            'language' => 'English',
            'quality' => 'Full HD',
            'description' => 'Prepared demo card for movie-style channel placement and preview.',
            'stream_url' => 'https://mojenetwork.github.io/sample-video-files/playlist.m3u8',
            'logo_url' => 'logo.png',
            'accent' => '#f39c12',
            'status' => 'active',
        ],
        [
            'id' => 'demo-kids',
            'slug' => 'demo-kids',
            'name' => 'Demo Kids',
            'category' => 'Kids',
            'language' => 'Bangla',
            'quality' => 'HD',
            'description' => 'Use this slot for children content or educational TV channels.',
            'stream_url' => 'https://bitdash-a.akamaihd.net/content/sintel/hls/playlist.m3u8',
            'logo_url' => 'logo.png',
            'accent' => '#e85d75',
            'status' => 'active',
        ],
    ];
}

function getLiveTvChannelsFilePath(): string
{
    return __DIR__ . '/live_tv_channels.json';
}

function normalizeLiveTvSlug(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    return $value !== '' ? $value : 'channel-' . substr(md5((string) microtime(true)), 0, 8);
}

function normalizeLiveTvChannel(array $channel, array $existingSlugs = []): array
{
    $name = trim((string) ($channel['name'] ?? 'Untitled Channel'));
    $baseSlug = normalizeLiveTvSlug((string) ($channel['slug'] ?? $name));
    $slug = $baseSlug;
    $suffix = 2;

    while (in_array($slug, $existingSlugs, true)) {
        $slug = $baseSlug . '-' . $suffix;
        $suffix++;
    }

    $accent = trim((string) ($channel['accent'] ?? '#1f7ae0'));
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
        $accent = '#1f7ae0';
    }

    $status = strtolower(trim((string) ($channel['status'] ?? 'active')));
    if (!in_array($status, ['active', 'inactive'], true)) {
        $status = 'active';
    }

    return [
        'id' => trim((string) ($channel['id'] ?? $slug)) ?: $slug,
        'slug' => $slug,
        'name' => $name,
        'category' => trim((string) ($channel['category'] ?? 'General')) ?: 'General',
        'language' => trim((string) ($channel['language'] ?? 'Bangla')) ?: 'Bangla',
        'quality' => trim((string) ($channel['quality'] ?? 'HD')) ?: 'HD',
        'description' => trim((string) ($channel['description'] ?? '')) ?: 'Live TV channel stream.',
        'stream_url' => trim((string) ($channel['stream_url'] ?? '')),
        'logo_url' => trim((string) ($channel['logo_url'] ?? 'logo.png')) ?: 'logo.png',
        'accent' => $accent,
        'status' => $status,
    ];
}

function loadLiveTvChannels(bool $includeInactive = true): array
{
    $file = getLiveTvChannelsFilePath();
    $channels = [];

    if (is_file($file)) {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded)) {
            $usedSlugs = [];
            foreach ($decoded as $channel) {
                if (!is_array($channel)) {
                    continue;
                }

                $normalized = normalizeLiveTvChannel($channel, $usedSlugs);
                $usedSlugs[] = $normalized['slug'];
                $channels[] = $normalized;
            }
        }
    }

    if (empty($channels)) {
        $channels = getDefaultLiveTvChannels();
    }

    if (!$includeInactive) {
        $channels = array_values(array_filter($channels, static fn($channel) => ($channel['status'] ?? 'active') === 'active'));
    }

    return array_values($channels);
}

function saveLiveTvChannels(array $channels): bool
{
    $normalizedChannels = [];
    $usedSlugs = [];

    foreach ($channels as $channel) {
        if (!is_array($channel)) {
            continue;
        }

        $normalized = normalizeLiveTvChannel($channel, $usedSlugs);
        $usedSlugs[] = $normalized['slug'];
        $normalizedChannels[] = $normalized;
    }

    $json = json_encode($normalizedChannels, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }

    return file_put_contents(getLiveTvChannelsFilePath(), $json) !== false;
}
