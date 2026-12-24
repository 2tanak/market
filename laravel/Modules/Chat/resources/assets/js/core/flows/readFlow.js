export function collectUnreadMessageIds(messages, partnerId, limit = 60) {
  const idsToUpdate = [];

  for (let i = 0; i < messages.length; i++) {
    const m = messages[i];
    if (Number(m.sender_id) === Number(partnerId)) {
      if (Number(m.status) < 3 && m.server_id) {
        idsToUpdate.push(m.server_id);
      } else if (Number(m.status) === 3) {
        break;
      }
    }
    if (i >= limit) break;
  }

  return idsToUpdate;
}

export async function markChatAsReadFlow({
  messages,
  partnerId,
  chatId,
  http,
  channels = 'action',
  limit = 60,
  onSuccess,
  onError,
}) {
  if (!partnerId || !chatId || !Array.isArray(messages) || messages.length === 0) {
    return null;
  }

  const idsToUpdate = collectUnreadMessageIds(messages, partnerId, limit);
  if (idsToUpdate.length === 0) {
    return null;
  }

  try {
    const response = await http.post('/api/mark-as-read', {
      channels,
      message_ids: idsToUpdate,
      sender_id: partnerId,
      status: 3,
      chat_id: chatId,
    });

    const updatedIds = response?.data?.ids ?? response?.ids;
    if (onSuccess) {
      onSuccess({ ids: updatedIds, chatId, partnerId, response });
    }

    return response;
  } catch (err) {
    console.error('Не удалось обновить статус "прочитано"', err?.response?.data || err);
    if (onError) {
      onError(err);
    }
    return null;
  }
}
