// Picks the real-time transport based on config.js: the Socket.io client
// (server/, Node.js) or the HTTP-polling client (server-php/, PHP+MySQL).
// Both expose the same on/off/emit/connect/disconnect surface, so App.js
// doesn't need to know or care which one it's talking to.
import { io } from 'socket.io-client';
import { SERVER_URL, TRANSPORT } from './config';
import { PollingClient } from './polling';

function createSocketIoClient() {
  return io(SERVER_URL, {
    autoConnect: false,
    transports: ['polling', 'websocket'],
  });
}

export const socket = TRANSPORT === 'polling' ? new PollingClient(SERVER_URL) : createSocketIoClient();

// The one plain (non-realtime) HTTP route the app calls outside the
// socket/polling protocol — each backend exposes it at a different path.
export const TOPICS_PATH = TRANSPORT === 'polling' ? '/api/topics.php' : '/topics';
