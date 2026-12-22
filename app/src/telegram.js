// Safely talks to the Telegram Mini Apps JS SDK when the game is opened
// inside Telegram (window.Telegram.WebApp). Everywhere else — Expo Go, a
// plain browser, a native build — these calls are simply no-ops.
function getTelegramWebApp() {
  if (typeof window === 'undefined' || !window.Telegram || !window.Telegram.WebApp) {
    return null;
  }
  return window.Telegram.WebApp;
}

export function initTelegramWebApp() {
  const tg = getTelegramWebApp();
  if (!tg) return null;
  try {
    tg.ready();
    tg.expand();
    if (typeof tg.disableVerticalSwipes === 'function') tg.disableVerticalSwipes();
    if (tg.setHeaderColor) tg.setHeaderColor('#0b1120');
    if (tg.setBackgroundColor) tg.setBackgroundColor('#0b1120');
  } catch (err) {
    // Telegram SDK quirks shouldn't ever break the game itself.
  }
  return tg;
}

// Shows/hides Telegram's native back button (top-left, inside the Telegram
// chrome) and wires a single click handler. Calling this again replaces the
// previous handler, so callers don't need to manually off() beforehand.
let currentBackHandler = null;
export function setTelegramBackButton(visible, onClick) {
  const tg = getTelegramWebApp();
  if (!tg || !tg.BackButton) return;
  try {
    if (currentBackHandler) {
      tg.BackButton.offClick(currentBackHandler);
      currentBackHandler = null;
    }
    if (visible && onClick) {
      currentBackHandler = onClick;
      tg.BackButton.onClick(onClick);
      tg.BackButton.show();
    } else {
      tg.BackButton.hide();
    }
  } catch (err) {
    // ignore — never let this break navigation
  }
}

// Asks Telegram to prompt for confirmation before closing the Mini App, so
// a stray swipe-down doesn't drop a player mid-game.
export function setTelegramClosingConfirmation(enabled) {
  const tg = getTelegramWebApp();
  if (!tg) return;
  try {
    if (enabled && typeof tg.enableClosingConfirmation === 'function') {
      tg.enableClosingConfirmation();
    } else if (!enabled && typeof tg.disableClosingConfirmation === 'function') {
      tg.disableClosingConfirmation();
    }
  } catch (err) {
    // ignore
  }
}
