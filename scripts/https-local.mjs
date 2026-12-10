import { readFileSync } from 'node:fs';
import { request as forward } from 'node:http';
import { createServer } from 'node:https';

const [certificate, privateKey] = process.argv.slice(2);
if (!certificate || !privateKey) {
    console.error('Uso: node scripts/https-local.mjs <certificado.pem> <clave.pem>');
    process.exit(1);
}

const server = createServer({
    cert: readFileSync(certificate),
    key: readFileSync(privateKey),
    minVersion: 'TLSv1.2',
}, (incoming, outgoing) => {
    if (!['localhost:8443', '127.0.0.1:8443'].includes(incoming.headers.host)
        || !incoming.url?.startsWith('/')) {
        outgoing.writeHead(400).end();
        return;
    }
    const headers = { ...incoming.headers };
    for (const name of Object.keys(headers)) {
        if (name.startsWith('x-forwarded-') || ['forwarded', 'connection', 'upgrade'].includes(name)) {
            delete headers[name];
        }
    }
    headers['x-forwarded-proto'] = 'https';
    const backend = forward({
        hostname: '127.0.0.1',
        port: 8010,
        method: incoming.method,
        path: incoming.url,
        headers,
        timeout: 40000,
    }, response => {
        outgoing.writeHead(response.statusCode, response.headers);
        response.pipe(outgoing);
    });
    backend.on('timeout', () => backend.destroy());
    backend.on('error', () => {
        if (outgoing.headersSent) outgoing.destroy();
        else outgoing.writeHead(502).end('Inicia el servidor local de Laravel en el puerto 8010.');
    });
    outgoing.on('close', () => backend.destroy());
    incoming.pipe(backend);
});

server.listen(8443, '127.0.0.1', () => console.log('Feria UTH disponible en https://127.0.0.1:8443'));
