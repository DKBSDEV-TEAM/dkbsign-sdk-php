<?php

declare(strict_types=1);

namespace DKBSign\Services;

use GuzzleHttp\Client;

final class HttpClient
{
    public function __construct(public string $bearerToken) {}

    public function post(string $url, array $payload): HttpResponse
    {
        $response = new Client()->post($url, [
            'multipart' => $payload,
            'headers' => ['Authorization' => 'Bearer '.$this->bearerToken],
        ]);

        return new HttpResponse(
            body: json_decode((string) $response->getBody(), true),
            statusCode: $response->getStatusCode()
        );
    }

    public function get(string $url, array $query = []): HttpResponse
    {
        $response = new Client()->get($url, [
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$this->bearerToken,

            ],
            'query' => $query,
        ]);

        return new HttpResponse(
            body: json_decode((string) $response->getBody(), true),
            statusCode: $response->getStatusCode()
        );
    }

    public function postJson(string $url, array $payload = []): HttpResponse
    {
        $response = new Client()->post($url, [
            'json' => $payload,
            'headers' => ['Authorization' => 'Bearer '.$this->bearerToken],
        ]);

        return new HttpResponse(
            body: json_decode((string) $response->getBody(), true),
            statusCode: $response->getStatusCode()
        );
    }

    public function putJson(string $url, array $payload = []): HttpResponse
    {
        $response = new Client()->put($url, [
            'json' => $payload,
            'headers' => ['Authorization' => 'Bearer '.$this->bearerToken],
        ]);

        return new HttpResponse(
            body: json_decode((string) $response->getBody(), true),
            statusCode: $response->getStatusCode()
        );
    }

    public function delete(string $url): HttpResponse
    {
        $response = new Client()->delete($url, [
            'headers' => ['Authorization' => 'Bearer '.$this->bearerToken],
        ]);

        $raw = (string) $response->getBody();
        $decoded = $raw === '' ? null : json_decode($raw, true);

        return new HttpResponse(
            body: is_array($decoded) ? $decoded : ['raw' => $raw],
            statusCode: $response->getStatusCode()
        );
    }

    /**
     * Binary download (e.g. signed PDF). Body is `['content' => <bytes>, 'content_type' => …]`.
     */
    public function getBinary(string $url, array $query = []): HttpResponse
    {
        $response = new Client()->get($url, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->bearerToken,
            ],
            'query' => $query,
        ]);

        $contentType = $response->getHeaderLine('Content-Type') ?: 'application/octet-stream';

        return new HttpResponse(
            body: [
                'content' => (string) $response->getBody(),
                'content_type' => $contentType,
            ],
            statusCode: $response->getStatusCode()
        );
    }
}
