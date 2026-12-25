import { defineStore } from 'pinia';
import { createOnlineFlow } from '../core/flows/onlineFlow.js';

const onlineFlow = createOnlineFlow();

export default defineStore('online', {
  state: () => ({
    timeOnline: 20000,
    isOnline: false,
  }),
  actions: {
    setIsOnline(payload) {
      this.isOnline = payload;
    },
    switchOnlineStatus(socket) {
      onlineFlow.switchOnlineStatus(socket, {
        isOnline: this.isOnline,
        delayMs: this.timeOnline,
        setIsOnline: (val) => this.setIsOnline(val),
      });
    },
    startOfflineTimer(socket) {
      onlineFlow.startOfflineTimer(socket, {
        delayMs: this.timeOnline,
        setIsOnline: (val) => this.setIsOnline(val),
      });
    },
    clearGlobalTimer() {
      onlineFlow.clearGlobalTimer();
    },
  },
});
