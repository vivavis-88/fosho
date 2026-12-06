/**
 * Optional zero-dependency MEMOLOG Real-Time WebSocket Relay Server (RFC 6455).
 *
 * MEMOLOG works out of the box with zero daemons using real-time Server-Sent Events (SSE).
 * Teams wanting direct WebSocket push can start this relay alongside Apache/Laragon:
 *
 *   node realtime/ws_server.mjs
 *
 * Environment variables (optional):
 *   WS_PORT=8090            (browser WebSocket endpoint: ws://127.0.0.1:8090/?order_id=123)
 *   WS_INTERNAL_PORT=8091   (local HTTP publish bridge called by MessageController)
 */

import http from 'node:http';
import crypto from 'node:crypto';

const WS_PORT = Number(process.env.WS_PORT || 8090);
const INTERNAL_PORT = Number(process.env.WS_INTERNAL_PORT || 8091);

/** @type {Map<string, Set<import('node:net').Socket>>} */
const rooms = new Map();

function encodeWsTextFrame(text) {
  const payload = Buffer.from(text, 'utf8');
  const len = payload.length;
  let header;
  if (len < 126) {
    header = Buffer.from([0x81, len]);
  } else if (len < 65536) {
    header = Buffer.alloc(4);
    header[0] = 0x81;
    header[1] = 126;
    header.writeUInt16BE(len, 2);
  } else {
    header = Buffer.alloc(10);
    header[0] = 0x81;
    header[1] = 127;
    header.writeBigUInt64BE(BigInt(len), 2);
  }
  return Buffer.concat([header, payload]);
}

function broadcast(orderId, data) {
  const key = String(orderId);
  const clients = rooms.get(key);
  if (!clients || clients.size === 0) return;
  const frame = encodeWsTextFrame(JSON.stringify(data));
  for (const sock of clients) {
    if (!sock.destroyed) {
      sock.write(frame);
    } else {
      clients.delete(sock);
    }
  }
}

const wsHttpServer = http.createServer((_req, res) => {
  res.writeHead(200, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ ok: true, service: 'memolog-ws-relay' }));
});

wsHttpServer.on('upgrade', (req, socket) => {
  const url = new URL(req.url || '/', `http://127.0.0.1:${WS_PORT}`);
  const orderId = url.searchParams.get('order_id') || '';
  const wsKey = req.headers['sec-websocket-key'];
  if (!orderId || !wsKey) {
    socket.destroy();
    return;
  }

  const accept = crypto
    .createHash('sha1')
    .update(wsKey + '258EAFA5-E914-47DA-95CA-C5AB0DC85B11')
    .digest('base64');

  socket.write(
    'HTTP/1.1 101 Switching Protocols\r\n' +
    'Upgrade: websocket\r\n' +
    'Connection: Upgrade\r\n' +
    `Sec-WebSocket-Accept: ${accept}\r\n\r\n`
  );

  if (!rooms.has(orderId)) rooms.set(orderId, new Set());
  rooms.get(orderId).add(socket);

  const cleanup = () => {
    const set = rooms.get(orderId);
    if (set) {
      set.delete(socket);
      if (set.size === 0) rooms.delete(orderId);
    }
  };
  socket.on('close', cleanup);
  socket.on('error', cleanup);
});

const internalBridge = http.createServer((req, res) => {
  if (req.method !== 'POST') {
    res.writeHead(405);
    res.end();
    return;
  }
  let body = '';
  req.on('data', (chunk) => { body += chunk; });
  req.on('end', () => {
    try {
      const msg = JSON.parse(body);
      if (msg && msg.order_id) {
        broadcast(msg.order_id, msg);
      }
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end('{"ok":true}');
    } catch {
      res.writeHead(400);
      res.end('{"ok":false}');
    }
  });
});

wsHttpServer.listen(WS_PORT, '127.0.0.1', () => {
  console.log(`[MEMOLOG WS] WebSocket relay listening on ws://127.0.0.1:${WS_PORT}`);
});
internalBridge.listen(INTERNAL_PORT, '127.0.0.1', () => {
  console.log(`[MEMOLOG WS] Internal PHP publish bridge on http://127.0.0.1:${INTERNAL_PORT}`);
});
