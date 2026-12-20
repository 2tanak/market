import axios from 'axios';
import { io } from 'socket.io-client';

export const APP_HOST = process.env.URL;
export const REFERER_URL = `http://${APP_HOST}`;
export const API_URL = process.env.INTERNAL_API_URL || 'http://nginx';
export const SOCKET_URL = `http://${APP_HOST}:${process.env.PORT || 3000}`;
export const REDIS_PORT = Number(process.env.REDIS_PORT || 6379);

export const nodeHttp = axios.create({
    adapter: 'http',
});

export async function loginUser(email, password = '12345678') {
    const csrfRes = await nodeHttp.get(`${API_URL}/login`, {
        headers: { Referer: REFERER_URL },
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
                Referer: REFERER_URL,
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

export async function loadFakeReadMarkUsers(cmdRedis) {
    const raw = await cmdRedis.get('laravel_database_read_mark:users');
    if (!raw) {
        throw new Error('Не найдены фейковые пользователи в Redis (read_mark:users)');
    }
    return JSON.parse(raw);
}

export async function loadAdvertFirstMsgContext(cmdRedis) {
    const raw = await cmdRedis.get('laravel_database_advert_first_msg:context');
    if (!raw) {
        throw new Error('Не найден контекст теста в Redis (advert_first_msg:context)');
    }
    return JSON.parse(raw);
}

export async function loginUserWithCookies(email, password = '12345678') {
    const csrfRes = await nodeHttp.get(`${API_URL}/login`, {
        headers: { Referer: REFERER_URL },
    });
    const initCookies = csrfRes.headers['set-cookie'] || [];
    const cookieMap = new Map();
    for (const c of initCookies) {
        const pair = c.split(';')[0];
        const eqIdx = pair.indexOf('=');
        if (eqIdx > 0) cookieMap.set(pair.slice(0, eqIdx), pair.slice(eqIdx + 1));
    }

    const initCookieHeader = [...cookieMap.entries()].map(([k, v]) => `${k}=${v}`).join('; ');
    const xsrfToken = cookieMap.has('XSRF-TOKEN') ? decodeURIComponent(cookieMap.get('XSRF-TOKEN')) : '';

    const response = await nodeHttp.post(
        `${API_URL}/api/login`,
        { email, password },
        {
            headers: {
                Accept: 'application/json',
                Referer: REFERER_URL,
                Cookie: initCookieHeader,
                'X-XSRF-TOKEN': xsrfToken,
            },
        }
    );

    const loginCookies = response.headers['set-cookie'] || [];
    for (const c of loginCookies) {
        const pair = c.split(';')[0];
        const eqIdx = pair.indexOf('=');
        if (eqIdx > 0) cookieMap.set(pair.slice(0, eqIdx), pair.slice(eqIdx + 1));
    }

    const authCookieHeader = [...cookieMap.entries()].map(([k, v]) => `${k}=${v}`).join('; ');

    return {
        ...response.data,
        cookieHeader: authCookieHeader,
    };
}

export function configureGlobalAxios(token) {
    const prevBaseURL = axios.defaults.baseURL;
    const prevAdapter = axios.defaults.adapter;
    const prevAuth = axios.defaults.headers.common['Authorization'];
    const prevAccept = axios.defaults.headers.common['Accept'];

    axios.defaults.baseURL = API_URL;
    axios.defaults.adapter = 'http';
    axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    axios.defaults.headers.common['Accept'] = 'application/json';

    return () => {
        axios.defaults.baseURL = prevBaseURL;
        axios.defaults.adapter = prevAdapter;
        if (prevAuth === undefined) {
            delete axios.defaults.headers.common['Authorization'];
        } else {
            axios.defaults.headers.common['Authorization'] = prevAuth;
        }
        if (prevAccept === undefined) {
            delete axios.defaults.headers.common['Accept'];
        } else {
            axios.defaults.headers.common['Accept'] = prevAccept;
        }
    };
}
