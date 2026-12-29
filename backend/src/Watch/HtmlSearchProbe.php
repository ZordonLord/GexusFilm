<?php

declare(strict_types=1);

namespace App\Watch;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Throwable;

final class HtmlSearchProbe implements WatchProbeInterface
{
    private const MAX_RESPONSE_BYTES = 1572864;
    private const MAX_ANCHORS = 600;
    private const USER_AGENT = 'GexusFilmBot/1.0 (+https://gexusfilm.net)';

    public function __construct(
        private ClientInterface $client,
        private int $timeoutSeconds = 5,
    ) {
    }

    public function probe(array $provider, array $media): array
    {
        $query = $this->buildQuery($media);
        if ($query === '') {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'empty_title');
        }

        $searchUrl = $this->buildSearchUrl($provider, $query);
        if ($searchUrl === null) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'invalid_provider_url');
        }

        try {
            $response = $this->client->request('GET', $searchUrl, [
                'http_errors' => false,
                'allow_redirects' => false,
                'timeout' => $this->timeoutSeconds,
                'connect_timeout' => min(3, $this->timeoutSeconds),
                'headers' => [
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'text/html,application/xhtml+xml',
                    'Accept-Language' => 'ru-RU,ru;q=0.9,en;q=0.5',
                ],
            ]);
        } catch (GuzzleException $exception) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'request_failed');
        }

        $statusCode = $response->getStatusCode();
        if (in_array($statusCode, [401, 403, 429], true)) {
            return $this->result(WatchAvailabilityStatus::BLOCKED, error: 'http_' . $statusCode);
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'http_' . $statusCode);
        }

        $body = (string) $response->getBody();
        if ($body === '' || strlen($body) > self::MAX_RESPONSE_BYTES) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'invalid_body_size');
        }

        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        if ($contentType !== '' && !str_contains($contentType, 'text/html') && !str_contains($contentType, 'application/xhtml')) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'unexpected_content_type');
        }

        try {
            return $this->parse($body, $searchUrl, $provider, $media);
        } catch (Throwable) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'parse_failed');
        }
    }

    /** @param array<string, mixed> $provider */
    private function buildSearchUrl(array $provider, string $query): ?string
    {
        $baseUrl = (string) ($provider['search_url'] ?? '');
        $queryParam = (string) ($provider['search_query_param'] ?? '');
        if ($baseUrl === '' || $queryParam === '') {
            return null;
        }

        $parts = parse_url($baseUrl);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return null;
        }

        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl . $separator . rawurlencode($queryParam) . '=' . rawurlencode($query);
    }

    /** @param array<string, mixed> $provider @param array<string, mixed> $media */
    private function parse(string $html, string $searchUrl, array $provider, array $media): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'html_load_failed');
        }

        $aliases = $this->titleAliases($media);
        $year = $this->year($media);
        $allowedHosts = array_map('strtolower', (array) ($provider['allowed_hosts'] ?? []));
        $xpath = new DOMXPath($document);
        $anchors = $xpath->query('//a[@href]');
        if ($anchors === false) {
            return $this->result(WatchAvailabilityStatus::UNKNOWN, error: 'xpath_failed');
        }

        $possible = null;
        $seen = 0;
        foreach ($anchors as $anchor) {
            if (!$anchor instanceof DOMElement || ++$seen > self::MAX_ANCHORS) {
                break;
            }

            $href = trim($anchor->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('/^(javascript|mailto|tel):/i', $href) === 1) {
                continue;
            }

            $resolvedUrl = $this->resolveUrl($searchUrl, $href);
            if ($resolvedUrl === null) {
                continue;
            }

            $parts = parse_url($resolvedUrl);
            if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
                continue;
            }

            $host = strtolower((string) ($parts['host'] ?? ''));
            if ($allowedHosts !== [] && !in_array($host, $allowedHosts, true)) {
                continue;
            }

            $anchorText = $this->normalize($anchor->textContent);
            $contextText = $anchorText;
            if ($anchor->parentNode !== null) {
                $contextText = $this->normalize($anchor->parentNode->textContent);
            }

            if (!$this->matchesTitle($anchorText, $contextText, $aliases)) {
                continue;
            }

            $matchedTitle = trim((string) preg_replace('/\s+/u', ' ', $anchor->textContent));
            if ($year !== '' && str_contains($contextText, $year)) {
                $result = $this->result(
                    WatchAvailabilityStatus::CONFIRMED,
                    $resolvedUrl,
                    $matchedTitle,
                    100,
                );

                return $result;
            }

            if ($possible === null) {
                $possible = $this->result(
                    WatchAvailabilityStatus::POSSIBLE,
                    $resolvedUrl,
                    $matchedTitle,
                    70,
                );
            }
        }

        return $possible ?? $this->result(WatchAvailabilityStatus::NOT_FOUND);
    }

    /** @param list<string> $aliases */
    private function matchesTitle(string $anchorText, string $contextText, array $aliases): bool
    {
        foreach ($aliases as $alias) {
            if (str_contains($anchorText, $alias) || str_contains($contextText, $alias)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function titleAliases(array $media): array
    {
        $titles = [];
        foreach (['title', 'name', 'original_title', 'original_name'] as $field) {
            $value = $this->normalize((string) ($media[$field] ?? ''));
            if ($value !== '') {
                $titles[] = $value;
            }
        }

        foreach (($media['alternative_titles']['titles'] ?? []) as $alternative) {
            if (!is_array($alternative)) {
                continue;
            }

            $value = $this->normalize((string) ($alternative['title'] ?? ''));
            if ($value !== '') {
                $titles[] = $value;
            }
        }

        return array_values(array_unique($titles));
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value);
        $value = str_replace('ё', 'е', $value);
        $value = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private function year(array $media): string
    {
        foreach (['release_date', 'first_air_date'] as $field) {
            $date = (string) ($media[$field] ?? '');
            if (preg_match('/^(\d{4})/', $date, $matches) === 1) {
                return $matches[1];
            }
        }

        return '';
    }

    private function buildQuery(array $media): string
    {
        $title = trim((string) ($media['title'] ?? $media['name'] ?? ''));
        if ($title === '') {
            return '';
        }

        $year = $this->year($media);

        return trim($title . ($year !== '' ? ' ' . $year : ''));
    }

    private function resolveUrl(string $baseUrl, string $href): ?string
    {
        try {
            $resolved = UriResolver::resolve(new Uri($baseUrl), new Uri($href));
        } catch (Throwable) {
            return null;
        }

        return (string) $resolved;
    }

    private function result(
        string $status,
        ?string $foundUrl = null,
        ?string $matchedTitle = null,
        int $confidence = 0,
        ?string $error = null,
    ): array {
        return [
            'status' => $status,
            'found_url' => $foundUrl,
            'matched_title' => $matchedTitle,
            'confidence' => $confidence,
            'error' => $error,
        ];
    }
}
