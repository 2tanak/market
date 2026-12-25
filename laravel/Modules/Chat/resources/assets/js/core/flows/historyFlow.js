export async function fetchAndSyncMessagesFlow({
  chat_id,
  currentPage = 1,
  getCurrentChatId,
  fetchMessages,
  setMessages,
}) {
  if (!chat_id) {
    setMessages([]);
    return;
  }

  try {
    const res = await fetchMessages({
      chat_id,
      created_at: 0,
      newm: 1,
      page: currentPage,
    });

    if (getCurrentChatId() !== chat_id) {
      return;
    }

    const data = Array.isArray(res?.data) ? res.data : [];
    setMessages(data);
  } catch (error) {
    console.error(
      'Ошибка первичной загрузки сообщений:',
      error?.response?.data || error,
    );
    if (getCurrentChatId() === chat_id) {
      setMessages([]);
    }
  }
}

export async function loadMoreFlow({
  chat_id,
  hasMore,
  loadPartition,
  messages,
  getCurrentChatId,
  setLoadPartition,
  fetchMessages,
  uniqueArray,
  setMessages,
}) {
  if (!hasMore) {
    return;
  }

  if (!chat_id || loadPartition || messages.length === 0) {
    return;
  }

  const lastTime = messages[messages.length - 1]?.created_at;
  if (!lastTime) {
    return;
  }

  setLoadPartition(true);

  try {
    const response = await fetchMessages({
      chat_id,
      created_at: lastTime,
      newm: 0,
    });

    // Защита от гонки при переключении чата во время запроса
    if (getCurrentChatId() !== chat_id) {
      return;
    }

    const incoming = Array.isArray(response?.data) ? response.data : [];

    uniqueArray(incoming, messages, (merged) => {
      setMessages(merged);
    });
  } catch (error) {
    console.error(
      'Ошибка догрузки истории сообщений:',
      error?.response?.data || error,
    );
  } finally {
    setLoadPartition(false);
  }
}
