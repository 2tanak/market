
let lastActivityAt = 0;
const ACTIVITY_THROTTLE_MS = 2000;

export const handleActivity = (socket, store) => {
  if (!socket || !store) return;

  const now = Date.now();
  if (store.isOnline && now - lastActivityAt < ACTIVITY_THROTTLE_MS) {
    return;
  }

  lastActivityAt = now;

  // 1. Если юзер был оффлайн — будим его и отправляем сокет
  if (!store.isOnline) {
    console.log("Vue: Юзер проснулся, отправляем online");
    socket.emit('status', 'online');
    store.setIsOnline(true);
  }

  // 2. Просто просим стор перезапустить таймер оффлайна
  store.startOfflineTimer(socket);
};
