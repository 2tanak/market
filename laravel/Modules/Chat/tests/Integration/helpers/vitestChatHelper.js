import axios from 'axios';
import { io } from 'socket.io-client';

export const API_URL = process.env.INTERNAL_API_URL || 'http://nginx';
export const SOCKET_URL = `http://127.0.0.1:${process.env.PORT || 3000}`;
export const REDIS_PORT = Number(process.env.REDIS_PORT || 6379);

export const nodeHttp = axios.create({
    adapter: 'http',
});

export async function loginUser(email, password = '12345678') {
    const csrfRes = await nodeHttp.get(`${API_URL}/login`, {
        headers: { Referer: 'http://127.0.0.1' },
    });
    const setCookies = csrfRes.headers['set-cookie'] || [];
    const cookieHeader = setCookies.map((c) => c.split(';')[0]).join('; ');
    const xsrfMatch = cookieHeader.match(/XSRF-TOKEN=([^;]+)/);
    const xsrfToken = xsrfMatch ? decodeURIComponent(xsrfMatch[1]) : '';

    const response = await nodeHttp.post(
        `${API_URL}/api/login`,
        { email, password },
        {
            headers: {
                Accept: 'application/json',
                Referer: 'http://127.0.0.1',
                Cookie: cookieHeader,
                'X-XSRF-TOKEN': xsrfToken,
            },
        }
    );
    return response.data;
}

export function connectRawSocket(authData) {
    const socket = io(SOCKET_URL, {
        transports: ['polling', 'websocket'],
        forceNew: true,
        auth: {
            token: authData.token,
            email: authData.user.email,
        },
    });

    const ready = new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('Таймаут подключения вспомогательного сокета к server.js')), 5000);
        socket.once('connect', () => {
            clearTimeout(timer);
            socket.emit('join', { id: authData.user.id });
            setTimeout(resolve, 150);
        });
        socket.once('connect_error', (err) => {
            clearTimeout(timer);
            reject(err);
        });
    });

    return { socket, ready };
}

export function waitMountedSocketReady(socket) {
    return new Promise((resolve, reject) => {
        if (socket.connected) {
            setTimeout(resolve, 150);
            return;
        }
        const timer = setTimeout(() => reject(new Error('Таймаут подключения SocketManager.vue к server.js')), 5000);
        socket.once('connect', () => {
            clearTimeout(timer);
            setTimeout(resolve, 150);
        });
        socket.once('connect_error', (err) => {
            clearTimeout(timer);
            reject(err);
        });
    });
}
