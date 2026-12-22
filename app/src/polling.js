// A Socket.io-shaped client backed by plain HTTP polling, for the PHP/MySQL
// backend (server-php/) on ordinary shared hosting that can't hold a
// persistent connection open. Implements the same on/off/emit/connect/
// disconnect surface App.js already uses, so App.js itself needs no changes
// — see network.js, which picks this or the real Socket.io client.
//
// Submitting an answer still goes out immediately as its own request (the
// speed-tiebreak scoring is unaffected); only *receiving* the next question/
// reveal/game-over is a little slower — up to about one polling interval.

const POLL_INTERVAL_MS = 1000;

export class PollingClient {
  constructor(baseUrl) {
    this.baseUrl = baseUrl.replace(/\/$/, '');
    this.listeners = {};
    this.code = null;
    this.playerId = null;
    this.pollTimer = null;
    this.prevStatus = null;
    this.prevCurrentIndex = null;
  }

  on(event, handler) {
    if (!this.listeners[event]) this.listeners[event] = new Set();
    this.listeners[event].add(handler);
  }

  off(event, handler) {
    if (this.listeners[event]) this.listeners[event].delete(handler);
  }

  _emit(event, data) {
    if (this.listeners[event]) {
      for (const handler of this.listeners[event]) handler(data);
    }
  }

  connect() {
    // No persistent connection to open — create_room/join_room are what
    // actually start talking to the server. Nothing to do here.
  }

  disconnect() {
    this._stopPolling();
    this.code = null;
    this.playerId = null;
    this.prevStatus = null;
    this.prevCurrentIndex = null;
  }

  async _post(path, body) {
    const res = await fetch(`${this.baseUrl}/api/${path}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    return res.json();
  }

  async _get(path, params) {
    const qs = new URLSearchParams(params).toString();
    const res = await fetch(`${this.baseUrl}/api/${path}?${qs}`);
    return res.json();
  }

  emit(event, payload, ack) {
    this._handleEmit(event, payload || {})
      .then((res) => { if (ack) ack(res); })
      .catch(() => { if (ack) ack({ ok: false, error: 'Нет связи с сервером' }); });
  }

  async _handleEmit(event, payload) {
    if (event === 'create_room') {
      const res = await this._post('create_room.php', { name: payload.name });
      if (res.ok) {
        this.code = res.code;
        this.playerId = res.playerId;
        this._startPolling();
      }
      return res;
    }
    if (event === 'join_room') {
      const res = await this._post('join_room.php', { name: payload.name, code: payload.code });
      if (res.ok) {
        this.code = res.code;
        this.playerId = res.playerId;
        this._startPolling();
      }
      return res;
    }
    if (event === 'start_game') {
      return this._post('start_game.php', {
        code: this.code,
        playerId: this.playerId,
        questionCount: payload.questionCount,
        topics: payload.topics,
      });
    }
    if (event === 'submit_answer') {
      return this._post('submit_answer.php', {
        code: this.code,
        playerId: this.playerId,
        optionIndex: payload.optionIndex,
      });
    }
    if (event === 'next_question') {
      return this._post('next_question.php', { code: this.code, playerId: this.playerId });
    }
    return { ok: false, error: 'Unknown event: ' + event };
  }

  _startPolling() {
    this._stopPolling();
    this._poll();
    this.pollTimer = setInterval(() => this._poll(), POLL_INTERVAL_MS);
  }

  _stopPolling() {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
  }

  async _poll() {
    if (!this.code || !this.playerId) return;
    let data;
    try {
      data = await this._get('room_state.php', { code: this.code, playerId: this.playerId });
    } catch (err) {
      return; // transient network hiccup — just try again next tick
    }
    if (!data || !data.ok) return;
    this._applySnapshot(data);
  }

  _applySnapshot(data) {
    this._emit('room_update', {
      code: this.code,
      hostId: data.hostId,
      status: data.status,
      players: data.players,
      totalQuestions: data.totalQuestions,
    });

    const statusChanged = data.status !== this.prevStatus;
    const indexChanged = data.currentIndex !== this.prevCurrentIndex;

    if (data.status === 'question' && (statusChanged || indexChanged)) {
      this._emit('question', data.question);
    }
    if (data.status === 'reveal' && statusChanged) {
      this._emit('reveal', data.reveal);
    }
    if (data.status === 'finished' && statusChanged) {
      this._emit('game_over', { scores: data.scores });
    }

    this.prevStatus = data.status;
    this.prevCurrentIndex = data.currentIndex;
  }
}
