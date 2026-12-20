<?php

namespace Soranoiseki\BookGroup\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Soranoiseki\BookGroup\Models\Library\BookDatabase;

/**
 * Looks up title, author and publisher of an ISBN. Answers are cached in the book_database table,
 * so each ISBN is only requested from Google Books once.
 */
class BookMetadataService
{
    /**
     * @return array{title:?string,subtitle:?string,author:?string,publisher:?string,cover_url:?string}|null  null = ISBN not found
     * @param bool $refresh ignore the cached answer and ask Google Books again
     * @throws BookLookupException when the lookup service itself is unusable (no key, quota used up, outage)
     */
    public function find(string $isbn, bool $refresh = false): ?array
    {
        // $refresh skips the cache and overwrites it with the fresh answer (re-scan of a book).
        $cached = $refresh ? null : BookDatabase::where('isbn', $isbn)->first();
        if ($cached) {
            return $this->map(json_decode((string) $cached->data, true) ?: []);
        }

        $key = (string) config('services.google_books.key');
        if ($key === '') {
            throw new BookLookupException('Google Books API Key 未配置（请在 .env 中设置 GOOGLE_BOOKS_API_KEY），无法在线查询。请手动填写。');
        }

        try {
            $response = Http::timeout(8)->get('https://www.googleapis.com/books/v1/volumes', ['q' => 'isbn:' . $isbn, 'key' => $key]);
        } catch (ConnectionException $e) {
            throw new BookLookupException('无法连接 Google Books（API 错误），请稍后重试或手动填写。', 0, $e);
        }

        if (in_array($response->status(), [400, 401, 403], true)) {
            throw new BookLookupException('Google Books API 错误：API Key 无效、未启用 Books API 或被限制（HTTP ' . $response->status() . '）。请手动填写。');
        }
        if ($response->status() === 429) {
            throw new BookLookupException('Google Books API 错误：今日查询额度已用完。请明天再试，或手动填写。');
        }
        if (!$response->successful()) {
            throw new BookLookupException('Google Books API 错误（HTTP ' . $response->status() . '），请稍后重试或手动填写。');
        }
        if ((int) $response->json('totalItems', 0) === 0) {
            return null;
        }

        $info = $response->json('items.0.volumeInfo', []);
        BookDatabase::updateOrCreate(['isbn' => $isbn], ['data' => json_encode($info)]);

        return $this->map($info);
    }

    private function map(array $info): array
    {
        $cover = $info['imageLinks']['thumbnail'] ?? null;

        return [
            'title' => $info['title'] ?? null,
            'subtitle' => $info['subtitle'] ?? null,
            'author' => isset($info['authors']) ? implode(', ', $info['authors']) : null,
            'publisher' => $info['publisher'] ?? null,
            'cover_url' => $cover ? preg_replace('#^http://#', 'https://', $cover) : null,
        ];
    }
}
