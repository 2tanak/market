export const switchOnlineStatus = (socket, store) => {
  if (!socket || !store) return;
  store.switchOnlineStatus(socket);
};
