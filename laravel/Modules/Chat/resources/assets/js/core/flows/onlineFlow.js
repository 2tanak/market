export function createOnlineFlow({
  throttleMs = 2000,
  offlineDelayMs = 20000,
} = {}) {
  let lastActivityAt = 0;
  let globalTimerId = null;

  const clearGlobalTimer = () => {
    if (globalTimerId) {
      clearTimeout(globalTimerId);
      globalTimerId = null;
    }
  };

  const startOfflineTimer = (
    socket,
    { delayMs = offlineDelayMs, setIsOnline } = {},
  ) => {
    // 1. Если старый таймер тикает — гасим его
    if (globalTimerId) {
      clearTimeout(globalTimerId);
    }

    // 2. Запускаем новый таймаут бездействия
    globalTimerId = setTimeout(() => {
      if (socket && typeof socket.emit === 'function') {
        socket.emit('status', 'offline');
      }
      if (setIsOnline) setIsOnline(false);
      globalTimerId = null;
    }, delayMs);
  };

  const switchOnlineStatus = (
    socket,
    { isOnline = false, delayMs = offlineDelayMs, setIsOnline } = {},
  ) => {
    if (!socket) return;

    const now = Date.now();
    if (isOnline && now - lastActivityAt < throttleMs) {
      return;
    }

    lastActivityAt = now;

    // 1. Если юзер был оффлайн — будим его и отправляем сокет
    if (!isOnline) {
      socket.emit('status', 'online');
      if (setIsOnline) setIsOnline(true);
    }

    // 2. Перезапускаем таймер оффлайна
    startOfflineTimer(socket, { delayMs, setIsOnline });
  };

  return {
    switchOnlineStatus,
    startOfflineTimer,
    clearGlobalTimer,
  };
}
