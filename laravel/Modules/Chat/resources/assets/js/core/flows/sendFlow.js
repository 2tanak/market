export async function sendMessageFlow({
  rawText,
  senderId,
  sellerId,
  chatId = null,
  listingId = null,
  channels = 'action',
  createUuid,
  http,
  onBeforeSend,
  onOptimistic,
  onSuccess,
  onError,
  onFinally,
}) {
  const textTrim = (rawText || '').trim();
  if (!textTrim || !sellerId || (!chatId && !listingId)) {
    return null;
  }

  if (onBeforeSend) {
    onBeforeSend();
  }

  const message = {
    uuid: createUuid(),
    channels,
    text: textTrim,
    status: 1,
    seller_id: sellerId,
    sender_id: senderId,
    created_at: new Date().toISOString(),
    ...(chatId ? { chat_id: chatId } : { listing_id: listingId }),
  };

  if (onOptimistic) {
    onOptimistic(message);
  }

  try {
    const response = await http.post('/api/message', message);
    const savedMessage =
      response?.data?.message ??
      response?.message ??
      (response?.id || response?.server_id ? response : null);

    if (savedMessage) {
      const resolvedChatId = savedMessage.chat_id ?? chatId ?? null;
      const normalizedMessage = {
        ...message,
        ...savedMessage,
        uuid: savedMessage.uuid ?? message.uuid,
        server_id: savedMessage.server_id ?? savedMessage.id ?? null,
        chat_id: resolvedChatId,
        status: savedMessage.status ?? message.status,
        created_at: savedMessage.created_at ?? message.created_at,
      };

      if (onSuccess) {
        onSuccess({ savedMessage, normalizedMessage, resolvedChatId });
      }
    }

    return savedMessage;
  } catch (error) {
    console.error('Ошибка отправки сообщения:', error?.response?.data || error);
    if (onError) {
      onError({ message, textTrim, error });
    }
    return null;
  } finally {
    if (onFinally) {
      onFinally();
    }
  }
}
