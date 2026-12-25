export function updateUserUnread(users, msg, userPartner = null) {
  const { message, sender, chat_id, listing_id, listing_title } = msg;
  const existingUser = users.find(u => Number(u.chat_id) === Number(chat_id));

  if (existingUser) {
    const updatedUser = {
      ...existingUser,
      unread_count: (existingUser.unread_count || 0) + 1,
      last_message: message,
    };

    const nextUsers = [
      updatedUser,
      ...users.filter(u => Number(u.chat_id) !== Number(chat_id)),
    ];

    let nextPartner = null;
    if (userPartner) {
      nextPartner =
        Number(userPartner.chat_id) === Number(chat_id)
          ? updatedUser
          : userPartner;
    }

    return { users: nextUsers, userPartner: nextPartner };
  }

  const newEntry = {
    ...sender,
    ...(chat_id ? { chat_id } : {}),
    ...(listing_id ? { listing_id } : {}),
    ...(listing_title ? { listing_title } : {}),
    unread_count: 1,
    last_message: message,
  };

  return {
    users: [newEntry, ...users],
    userPartner: userPartner || null,
  };
}

export function resetUnread(users, chatId, totalUnread = 0) {
  const indexUser = users.findIndex(u => Number(u.chat_id) === Number(chatId));
  if (indexUser === -1) {
    return { users, totalUnread };
  }

  const target = users[indexUser];
  const unreadToClear = target.unread_count > 0 ? target.unread_count : 0;
  const nextTotalUnread = Math.max(0, totalUnread - unreadToClear);

  const active = [];
  const inactive = [];

  users.forEach((u, idx) => {
    const item = idx === indexUser && unreadToClear > 0
      ? { ...u, unread_count: 0 }
      : u;

    if (item.unread_count > 0) {
      active.push(item);
    } else {
      inactive.push(item);
    }
  });

  return {
    users: [...active, ...inactive],
    totalUnread: nextTotalUnread,
  };
}

export function updateUserTypingStatus(users, payload, userPartner = null) {
  const { userId, chat_id, status } = payload || {};
  const isTyping = Boolean(status);
  const hasChatId = chat_id !== undefined && chat_id !== null;

  const isTarget = item =>
    hasChatId
      ? Number(item?.chat_id) === Number(chat_id)
      : Number(item?.id) === Number(userId);

  const nextUsers = users.map(u =>
    isTarget(u) ? { ...u, typing: isTyping } : u
  );

  let nextPartner = null;
  if (userPartner) {
    nextPartner = isTarget(userPartner)
      ? { ...userPartner, typing: isTyping }
      : userPartner;
  }

  return { users: nextUsers, userPartner: nextPartner };
}

export function updateUserLastMessage(
  users,
  { partnerId, lastMessage, chatId = null },
  userPartner = null
) {
  const indexUser = chatId
    ? users.findIndex(u => Number(u.chat_id) === Number(chatId))
    : -1;

  if (indexUser !== -1) {
    const existingUser = users[indexUser];
    const updatedUser = {
      ...existingUser,
      ...(!existingUser.chat_id && chatId ? { chat_id: chatId } : {}),
      last_message: lastMessage,
    };

    const nextUsers = [
      updatedUser,
      ...users.filter((_, idx) => idx !== indexUser),
    ];

    let nextPartner = null;
    if (userPartner) {
      nextPartner =
        Number(userPartner.id) === Number(partnerId) ? updatedUser : userPartner;
    }

    return { users: nextUsers, userPartner: nextPartner };
  }

  if (userPartner && Number(userPartner.id) === Number(partnerId)) {
    const newEntry = {
      ...userPartner,
      ...(chatId ? { chat_id: chatId } : {}),
      last_message: lastMessage,
    };

    return {
      users: [newEntry, ...users],
      userPartner: newEntry,
    };
  }

  return { users, userPartner: userPartner || null };
}

export function updateUserOnlineStatus(users, data, userPartner = null) {
  const { userId, status } = data || {};

  const nextUsers = users.map(u => {
    if (Number(u.id) !== Number(userId)) {
      return u;
    }

    return {
      ...u,
      online: status,
      ...(status === 'offline' ? { typing: false } : {}),
    };
  });

  let nextPartner = null;
  if (userPartner) {
    nextPartner =
      Number(userPartner.id) === Number(userId)
        ? {
            ...userPartner,
            online: status,
            ...(status === 'offline' ? { typing: false } : {}),
          }
        : userPartner;
  }

  return { users: nextUsers, userPartner: nextPartner };
}
