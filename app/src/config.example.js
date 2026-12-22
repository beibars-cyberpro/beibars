// SETUP: copy this file to "config.js" in this same folder, then edit the
// address below. config.js is gitignored, so your personal address survives
// every future `git pull` — you only set it once.
//
// - Same WiFi/local testing: use your computer's LAN IP, e.g. "http://192.168.1.23:3001"
//   (find it with `ipconfig getifaddr en0` on Mac or `ipconfig` on Windows).
// - Node.js backend deployed to Render/Railway/Fly.io: use the https URL it gives
//   you, e.g. "https://quizduel-server.onrender.com"
// - PHP backend on your own shared hosting: use that domain, e.g.
//   "https://yourdomain.com/server-php"  (note the /server-php — point this at
//   wherever you uploaded that folder, not the domain root, unless it lives there).
// Both phones must use the SAME value here to end up in the same game.
export const SERVER_URL = 'http://192.168.1.23:3001';

// 'socketio' — the Node.js/Socket.io backend in server/ (instant, real-time).
// 'polling'  — the PHP/MySQL backend in server-php/ for plain shared hosting
//              (no persistent connections there, so the app asks the server
//              for updates about once a second instead of getting them pushed).
// Submitting an answer is still instant either way — only how fast you see
// the *next* question appear differs.
export const TRANSPORT = 'socketio';
