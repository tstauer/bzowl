import { connect } from 'node:net';
import { expect, test } from '@playwright/test';

/** What docker/nginx/nginx.conf adds to the app's answers. */

const ONE_YEAR = 'public, max-age=31536000, immutable';

test('pages, styles, and scripts are sent compressed', async ({ request }) => {
    const page = await request.get('/teams', { headers: { 'Accept-Encoding': 'gzip' } });
    expect(page.headers()['content-encoding']).toBe('gzip');
    // The theme's Vary stays: a cache keeps one copy per theme and encoding.
    expect(page.headers()['vary']).toContain('X-Theme');
    expect(page.headers()['vary']).toContain('Accept-Encoding');

    const html = await page.text();
    const style = html.match(/href="(\/assets\/styles\/app-[^"]+\.css)"/)![1];
    // Not just any script: the smallest ones are sent as they are.
    const script = html.match(/href="(\/assets\/vendor\/@hotwired\/turbo\/[^"]+\.js)"/)![1];
    for (const path of [style, script]) {
        const asset = await request.get(path, { headers: { 'Accept-Encoding': 'gzip' } });
        expect(asset.headers()['content-encoding'], path).toBe('gzip');
    }
});

// nginx before 1.29.7 asks the server behind it over HTTP/1.0 unless told
// otherwise. No browser does, so the request is written by hand.
test('a proxy that asks over HTTP/1.0 gets compressed answers too', async ({ baseURL }) => {
    const { hostname, port } = new URL(baseURL!);
    const head = await new Promise<string>((resolve, reject) => {
        let answer = '';
        const socket = connect(Number(port || 80), hostname, () => {
            socket.write(`GET /teams HTTP/1.0\r\nHost: ${hostname}\r\nVia: 1.0 proxy\r\nAccept-Encoding: gzip\r\n\r\n`);
        });
        socket.on('data', (chunk) => { answer += chunk.toString('latin1'); });
        socket.on('end', () => resolve(answer.split('\r\n\r\n')[0]));
        socket.on('error', reject);
    });

    expect(head).toMatch(/^HTTP\/1\.[01] 200 /);
    expect(head).toMatch(/^Content-Encoding: gzip$/mi);
});

test('a browser keeps an asset for a year, but no page and no missing asset', async ({ request }) => {
    const page = await request.get('/teams');
    expect(page.headers()['cache-control']).not.toContain('max-age=31536000');

    // The name changes with the content, so a kept copy is never outdated.
    const style = (await page.text()).match(/href="(\/assets\/styles\/app-[^"]+\.css)"/)![1];
    expect((await request.get(style)).headers()['cache-control']).toBe(ONE_YEAR);

    const missing = await request.get('/assets/styles/app-missing.css');
    expect(missing.status()).toBe(404);
    expect(missing.headers()['cache-control'] ?? '').not.toContain('max-age=31536000');
});
