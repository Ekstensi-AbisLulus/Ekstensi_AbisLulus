<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/**
 * Mengirim request "langsung" dari sesi browser yang sedang login (dusk.md aturan 13).
 *
 * Dipakai untuk langkah test plan "Kirim POST/PUT/PATCH/DELETE ... langsung".
 * Request dibuat oleh browser, sehingga cookie sesi dan token CSRF ikut terbawa.
 * Jangan memakai Http:: atau $this->post(): keduanya tidak melewati browser.
 */
trait SendsRawRequests
{
    /**
     * Kirim form tersembunyi (dengan _token dan _method) lalu tunggu halaman dimuat ulang,
     * sehingga redirect dan flash session teruji end-to-end.
     *
     * $fields boleh bersarang, mis. ['questions' => [['text' => 'A', 'options' => [['text' => 'x', 'is_correct' => true]]]]]
     * dikirim sebagai questions[0][text], questions[0][options][0][text], dst.
     * Nilai bool dikirim sebagai '1'/'0', null sebagai ''.
     *
     * Token CSRF diambil dari <meta name="csrf-token">, jadi panggil dari halaman aplikasi
     * biasa (bukan halaman error 403/404 bawaan Laravel). Form tidak bisa mengirim header,
     * sehingga cadangan cookie XSRF-TOKEN seperti di fetchJson() tidak berlaku di sini.
     *
     * @param  array<string, mixed>  $fields
     */
    protected function submitHiddenForm(Browser $browser, string $action, string $method = 'POST', array $fields = []): void
    {
        $payload = json_encode([
            'action' => $action,
            'method' => strtoupper($method),
            'fields' => $this->flattenFormFields($fields),
        ], JSON_THROW_ON_ERROR);

        $browser->waitForReload(function (Browser $b) use ($payload) {
            $b->script(<<<JS
                (function (cfg) {
                    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = cfg.action;
                    const addInput = (name, value) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = name;
                        input.value = value;
                        form.appendChild(input);
                    };
                    addInput('_token', token);
                    if (cfg.method !== 'POST') {
                        addInput('_method', cfg.method);
                    }
                    cfg.fields.forEach(([k, v]) => addInput(k, v));
                    document.body.appendChild(form);
                    form.submit();
                })({$payload});
            JS);
        });
    }

    /**
     * Kirim request JSON lewat fetch() dari browser dan kembalikan responsnya.
     *
     * Token CSRF diambil dari <meta name="csrf-token">. Bila halaman tidak punya meta itu
     * (mis. halaman error 403 bawaan Laravel), cookie XSRF-TOKEN dikirim sebagai header
     * X-XSRF-TOKEN, sehingga request tetap sampai ke middleware role/policy (403) alih-alih
     * ditolak CSRF (419).
     *
     * @param  array<string, mixed>  $body
     * @return array{status: int, body: string, json: ?array<string, mixed>}
     */
    protected function fetchJson(Browser $browser, string $url, string $method = 'POST', array $body = []): array
    {
        $payload = json_encode([
            'url' => $url,
            'method' => strtoupper($method),
            'body' => $body,
        ], JSON_THROW_ON_ERROR);

        $browser->script(<<<JS
            window.__duskFetchJson = null;
            (async function (cfg) {
                const headers = {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                if (token) {
                    headers['X-CSRF-TOKEN'] = token;
                } else {
                    // Halaman tanpa <meta name="csrf-token"> (mis. halaman error 403/404 bawaan Laravel):
                    // pakai cookie XSRF-TOKEN yang sudah disimpan browser, dikirim sebagai X-XSRF-TOKEN.
                    const cookie = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
                    headers['X-XSRF-TOKEN'] = cookie ? decodeURIComponent(cookie.substring('XSRF-TOKEN='.length)) : '';
                }
                const res = await fetch(cfg.url, {
                    method: cfg.method,
                    headers: headers,
                    body: cfg.method === 'GET' ? undefined : JSON.stringify(cfg.body),
                    credentials: 'same-origin',
                });
                const text = await res.text();
                let parsed = null;
                try { parsed = JSON.parse(text); } catch {}
                window.__duskFetchJson = { status: res.status, body: text, json: parsed };
            })({$payload});
        JS);

        $browser->waitUntil('window.__duskFetchJson !== null', 5);

        return $browser->script('return window.__duskFetchJson;')[0];
    }

    /**
     * Seperti fetchJson(), tetapi hanya mengembalikan status HTTP dan body mentah
     * (mis. untuk memastikan 403 Forbidden).
     *
     * @param  array<string, mixed>  $body
     * @return array{status: int, body: string}
     */
    protected function fetchStatus(Browser $browser, string $url, string $method = 'POST', array $body = []): array
    {
        $response = $this->fetchJson($browser, $url, $method, $body);

        return ['status' => $response['status'], 'body' => $response['body']];
    }

    /**
     * Ubah array (boleh bersarang) menjadi daftar pasangan [nama input, nilai].
     *
     * @param  array<array-key, mixed>  $fields
     * @return list<array{0: string, 1: string|int|float}>
     */
    private function flattenFormFields(array $fields, string $prefix = ''): array
    {
        $pairs = [];

        foreach ($fields as $key => $value) {
            $name = $prefix === '' ? (string) $key : "{$prefix}[{$key}]";

            if (is_array($value)) {
                array_push($pairs, ...$this->flattenFormFields($value, $name));

                continue;
            }

            $pairs[] = [$name, match (true) {
                is_bool($value) => $value ? '1' : '0',
                $value === null => '',
                $value instanceof \BackedEnum => $value->value,
                default => $value,
            }];
        }

        return $pairs;
    }
}
