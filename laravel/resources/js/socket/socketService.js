import { io } from 'socket.io-client';

let socketInstance = null;

const TRACE_STYLES = {
    HTTP: 'background:#0284c7;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    VALID: 'background:#16a34a;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    VALID_ERR: 'background:#dc2626;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    MYSQL: 'background:#2563eb;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    NODE: 'background:#9333ea;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    QUEUE: 'background:#d97706;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    WORKER: 'background:#ca8a04;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
    SOCKET: 'background:#059669;color:#fff;padding:1px 6px;border-radius:3px;font-weight:bold',
};

const attachTraceListener = (socket) => {
    socket.off('chat:trace');
    socket.on('chat:trace', (item) => {
        if (!item) return;
        const tag = item.tag || 'TRACE';
        const badgeStyle = TRACE_STYLES[tag] || TRACE_STYLES.HTTP;
        const timeStyle = 'color:#6b7280;font-family:monospace';
        if (item.data) {
            console.log(`%c[${item.time || ''}] %c${tag}%c ${item.message}`, timeStyle, badgeStyle, 'color:inherit', item.data);
        } else {
            console.log(`%c[${item.time || ''}] %c${tag}%c ${item.message}`, timeStyle, badgeStyle, 'color:inherit');
        }
    });
};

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

    attachTraceListener(socketInstance);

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