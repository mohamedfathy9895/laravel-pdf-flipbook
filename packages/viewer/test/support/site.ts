import { readFile } from 'node:fs/promises';
import { createServer, type IncomingMessage, type ServerResponse } from 'node:http';
import type { AddressInfo } from 'node:net';
import { extname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const dist = fileURLToPath(new URL('../../dist/', import.meta.url));
const TYPES: Record<string, string> = { '.mjs': 'text/javascript', '.css': 'text/css', '.wasm': 'application/wasm' };

/** Answers a request in place of the site, or returns false. */
export type Trouble = (request: IncomingMessage, response: ServerResponse) => boolean;

/**
 * A site with the viewer, and on another origin a storage that hands out links
 * for a limited time, like S3.
 */
export class Site {
  origin = '';
  storage = '';
  pdfs = new Map<string, Buffer>();
  /** The ranges of the PDFs that were sent. */
  ranges: { name: string; begin: number; end: number }[] = [];
  /** How many links were given, and for how many seconds they work. */
  links = 0;
  life = 3600;
  /** What the browser is told, when that differs. */
  promised: number | null = null;
  trouble: Trouble = () => false;
  knowsRanges = true;
  /** Content-Security-Policy of the page. */
  policy: string | null = null;
  /** Sizes of the pages that are given with the link. */
  sizes: [number, number][] | null = null;
  readonly #servers = [this.#server(false), this.#server(true)];

  static async open(): Promise<Site> {
    const site = new Site();
    [site.origin, site.storage] = await Promise.all(site.#servers.map((server) => new Promise<string>((resolve) => {
      server.listen(0, '127.0.0.1', () => resolve(`http://127.0.0.1:${(server.address() as AddressInfo).port}`));
    }))) as [string, string];
    return site;
  }

  reset(): void {
    this.pdfs.clear();
    this.ranges = [];
    this.links = 0;
    this.life = 3600;
    this.promised = null;
    this.trouble = () => false;
    this.sizes = null;
    this.policy = null;
    this.knowsRanges = true;
  }

  async close(): Promise<void> {
    await Promise.all(this.#servers.map((server) => new Promise((resolve) => {
      server.close(resolve);
      server.closeAllConnections();
    })));
  }

  #server(isStorage: boolean) {
    return createServer((request, response) => {
      this.#answer(request, response, isStorage).catch(() => response.destroy());
    });
  }

  async #answer(request: IncomingMessage, response: ServerResponse, isStorage: boolean): Promise<void> {
    const url = new URL(request.url!, 'http://site');
    const [, folder, ...rest] = url.pathname.split('/');
    const name = rest.join('/');
    if (isStorage) {
      response.setHeader('Access-Control-Allow-Origin', this.origin);
      response.setHeader('Access-Control-Expose-Headers', 'Accept-Ranges, Content-Length, Content-Range, ETag');
      if (request.method === 'OPTIONS') {
        response.writeHead(204, { 'Access-Control-Allow-Headers': 'Range', 'Access-Control-Allow-Methods': 'GET, HEAD' }).end();
        return;
      }
    }
    if (this.trouble(request, response)) return;
    const send = (type: string, body: string | Buffer): void => void response.writeHead(200, { 'Content-Type': type }).end(body);
    if (!folder && this.policy) response.setHeader('Content-Security-Policy', this.policy);
    if (name === 'site.css') return send('text/css', 'body { margin: 0; background: #888 } .book { height: 100vh }');
    if (!folder) return send('text/html', '<!doctype html><html lang="en"><meta charset="utf-8"><title>A site</title><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/dist/flipbook.css"><link rel="stylesheet" href="/own/site.css"><div class="book" id="book"></div>');
    if (folder === 'dist') return send(TYPES[extname(name)] ?? 'application/octet-stream', await readFile(join(dist, name)));
    if (folder === 'source') {
      this.links++;
      return send('application/json', JSON.stringify({ url: `${this.storage}/pdf/${name}?until=${Date.now() + this.life * 1000}`, expires_in: this.promised ?? this.life, pages: this.sizes }));
    }
    const pdf = folder === 'pdf' && this.pdfs.get(name);
    if (!pdf) return void response.writeHead(404).end();
    if (isStorage && !(Number(url.searchParams.get('until')) > Date.now())) return void response.writeHead(403).end('<Error>Request has expired</Error>');
    const range = /^bytes=(\d+)-(\d+)$/.exec(request.headers.range ?? '');
    if (!range || !this.knowsRanges) return send('application/pdf', pdf);
    const begin = Number(range[1]);
    const end = Math.min(Number(range[2]) + 1, pdf.length);
    this.ranges.push({ name, begin, end });
    response.writeHead(206, { 'Content-Type': 'application/pdf', 'Content-Range': `bytes ${begin}-${end - 1}/${pdf.length}`, 'Content-Length': end - begin }).end(pdf.subarray(begin, end));
  }
}
