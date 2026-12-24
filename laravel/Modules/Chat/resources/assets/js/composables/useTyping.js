import { onUnmounted } from 'vue';
import useUserStore from '@chat/stores/userStore';
import { getSocket } from '@socket/socketService';
import { createTypingFlow } from '../core/flows/typingFlow.js';

export function useTyping({ authUser, delay = 2000 }) {
  const userStore = useUserStore();
  const flow = createTypingFlow({ getSocket, delay });

  const handleTyping = () => {
    const partner = userStore.user_partner;
    flow.onInput({
      userId: authUser.value?.id,
      partnerId: partner?.id,
      chatId: partner?.chat_id ?? null,
    });
  };

  const stopTyping = (partnerIdOverride = null, chatIdOverride = null) => {
    flow.stop(partnerIdOverride, chatIdOverride);
  };

  onUnmounted(() => {
    flow.stop();
  });

  return { handleTyping, stopTyping };
}
