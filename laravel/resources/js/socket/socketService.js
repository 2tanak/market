import { io } from 'socket.io-client';

let socketInstance = null;

export const initSocket = (apitoken,userEmail) => {
    if (socketInstance && socketInstance.connected) return socketInstance;

    const host = import.meta.env.VITE_URL || window.location.hostname;
    const port = import.meta.env.VITE_PORT || 3000;
    const socketUrl = `http://${host}:${port}`;

    socketInstance = io(socketUrl, {
		//withCredentials: true,
        auth: {
          token: apitoken, // Берем из глобальной области
          email: userEmail
        }
    });

    return socketInstance;
};

export const getSocket = () => socketInstance;
export const disconnectSocket = () => {
    if (socketInstance) {
        socketInstance.disconnect();
        socketInstance = null;
    }
};
export const listenSoket = (currentSocket, channelName, updateState) => {
    const handler = (data, ack) => {
        console.log('listenSoket: Сработал слушатель на канале', channelName);
        updateState(data, ack);
    };
    currentSocket.on(channelName, handler);
    return () => currentSocket.off(channelName, handler);
};

export const joinRoom = (socket, user_id) => {
    console.log('Отправляем join для ID: ' + user_id);
    socket.emit('join', { id: user_id });
};