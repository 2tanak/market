import { onUnmounted } from 'vue';
import useOnlineStore from '@chat/stores/onlineStore.js';
import { getSocket } from '@socket/socketService';

export const switchOnlineStatus = (socket, store) => {
  if (!socket || !store) return;
  store.switchOnlineStatus(socket);
};

export function useOnlineStatus() {
  const isOnlineStore = useOnlineStore();

  const onlineStatus = () => {
    switchOnlineStatus(getSocket(), isOnlineStore);
  };

  onUnmounted(() => {
    isOnlineStore.clearGlobalTimer();
  });

  return { onlineStatus };
}
