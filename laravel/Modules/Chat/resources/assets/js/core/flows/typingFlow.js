export function createTypingFlow({ getSocket, delay = 2000 }) {
  let typingTimeout = null;
  let isTyping = false;
  let activeTarget = null;

  const stop = (partnerIdOverride = null, chatIdOverride = null) => {
    if (typingTimeout) {
      clearTimeout(typingTimeout);
      typingTimeout = null;
    }

    const targetPartnerId = partnerIdOverride ?? activeTarget?.partnerId ?? null;
    const targetChatId = chatIdOverride ?? activeTarget?.chat_id ?? null;
    const userId = activeTarget?.userId ?? null;

    if (isTyping && targetPartnerId && userId) {
      const activeSocket = getSocket?.();
      if (activeSocket) {
        activeSocket.emit('typing', {
          userId,
          partnerId: targetPartnerId,
          chat_id: targetChatId,
          status: false,
        });
      }
    }

    isTyping = false;
    activeTarget = null;
  };

  const onInput = ({ userId, partnerId, chatId = null }) => {
    const activeSocket = getSocket?.();
    if (!activeSocket || !partnerId || !userId) return;

    if (
      isTyping &&
      activeTarget &&
      (Number(activeTarget.partnerId) !== Number(partnerId) ||
        Number(activeTarget.chat_id ?? 0) !== Number(chatId ?? 0))
    ) {
      stop();
    }

    if (!isTyping) {
      isTyping = true;
      activeTarget = { userId, partnerId, chat_id: chatId };
      activeSocket.emit('typing', {
        userId,
        partnerId,
        chat_id: chatId,
        status: true,
      });
    }

    if (typingTimeout) {
      clearTimeout(typingTimeout);
    }

    typingTimeout = setTimeout(() => {
      stop(partnerId, chatId);
    }, delay);
  };

  return { onInput, stop };
}
