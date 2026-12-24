export function updateMessagesStatus(messages, payload) {
  const { message_ids = [], status } = payload || {};
  if (!Array.isArray(message_ids) || message_ids.length === 0) {
    return messages;
  }

  const idsSet = new Set(message_ids.map(id => Number(id)));

  return messages.map(m =>
    idsSet.has(Number(m.server_id))
      ? { ...m, status }
      : m
  );
}

export function updateMessageStatus(messages, payload) {
  const { uuid, status, created_at, server_id } = payload || {};
  if (!uuid) {
    return messages;
  }

  return messages.map(m =>
    m.uuid === uuid
      ? { ...m, status, created_at, server_id }
      : m
  );
}
