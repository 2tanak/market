<template>
    <!-- Ничего не рендерим -->
</template>

<script setup>
import { onMounted, onUnmounted, watch, ref, computed } from "vue";
import {
    initSocket,
    disconnectSocket,
    listenSoket,
    joinRoom,
} from "@base/socketService";

//import store
import useMessagesStore from "@chat/stores/MessagesStore";
import useUserStore from "@chat/stores/userStore";
//import useOnlineStore from '@chat/stores/onlineStore.js';

import { uniqueArray } from "@chat/utils/unigueArray";
import { toRaw } from "vue";
const socket = ref(null);
const isConnecting = ref(false);
let unsubscribe = null;

//props
const props = defineProps(["isReady"]);

//window
const authUser = window.authUser;
const apiToken = window.apiToken;

//store
const messagesStore = useMessagesStore();
const userStore = useUserStore();

//computed

//func

const handleIncomingMessage = (newMessage, ack) => {
    //return false;
    console.log("listenSoket start");
    const userId = authUser?.id;

    const message = [{ ...newMessage }];
    if (newMessage.sender_id == userId) {
        console.log("Мое сообщение");
        console.log(message);
        if (newMessage.event_type === "messages_read") {
            messagesStore.updateMessagesStatus(newMessage);
        } else {
            messagesStore.updateMessageStatus(newMessage);
        }
    } else {
        console.log("Сообщение от друга");
        userStore.updateUserTypingStatus({
            userId: newMessage.sender_id,
            chat_id: newMessage.chat_id,
            status: false,
        });
        if (
            messagesStore?.isOpen != null &&
            Number(messagesStore.isOpen) === Number(newMessage.chat_id)
        ) {
            console.log(newMessage.sender_id);
            console.log("чат открыт");
            const plainMessages = toRaw(messagesStore.selectedMessages).map(
                (m) => toRaw(m),
            );
            if (typeof ack === "function") {
                ack({ status: 3 });
            }

            const index = messagesStore.selectedMessages.findIndex(
                (m) => m.uuid === newMessage.uuid,
            );

            if (index === -1) {
                messagesStore.setMessage({ ...newMessage, status: 3 });
            }
        } else {
            console.log("чат закрыт");
            if (typeof ack === "function") {
                // сообщение получено клиентом
                ack({ status: 2 });
                message[0].status = 2;
            }
            const lastMessage = newMessage.last_message
                ? { ...newMessage.last_message, status: message[0].status }
                : message[0];

            userStore.setTotalUnreadPlus(1);
            userStore.updateUserUnread({
                sender_id: newMessage.sender_id,
                message: lastMessage,
                sender: newMessage.sender,
                chat_id: newMessage.chat_id,
                listing_id: newMessage.listing_id,
                listing_title: newMessage.listing_title,
            });
        }
    }
    // Сохранение в IndexedDB или локальную БД
    // insertUpdate(newMessage);
};

const startSocket = async () => {
    if (socket.value?.connected || isConnecting.value) return;
    console.log("startSocket");
    isConnecting.value = true;
    const s = await initSocket(apiToken, authUser?.email);
    socket.value = s;

    s.off("status_update");
    s.on("status_update", (data) => {
        console.log("online");
        console.log(data);
        userStore.updateUserOnlineStatus(data);
    });
    s.on("connect", () => {
        console.log("Socket Connected");
        joinRoom(s, authUser?.id);
    });
    
   
    s.off("status_typing");
    s.on("status_typing", (data) => {
        userStore.updateUserTypingStatus(data);
    });


    // Подписка на основной канал
    unsubscribe = listenSoket(
        s,
        "laravel_database_action:privat",
        (data, ack) => {
            handleIncomingMessage(data.message, ack);
        },
    );

    isConnecting.value = false;
};

const stopSocket = () => {
    if (unsubscribe) unsubscribe();
    disconnectSocket();
    socket.value = null;
    //if (timerId.value) clearTimeout(timerId.value);
};

watch(
    () => props.isReady,
    (val) => {
        console.log("socketManager: watch запущен");
        if (val) {
            startSocket();
            console.log("socketManager: startSocket запущен");
        } else {
            stopSocket();
        }
    },
    { immediate: true },
);

// Вместо AppState (React Native) используем Visibility API браузера
const handleVisibility = () => {
    if (document.hidden) {
        console.log("Вкладка скрыта");
        // stopSocket(); //рвать соединение как в мобилке
    } else {
        //if (props.isReady) startSocket();
    }
};

onMounted(() => {
    document.addEventListener("visibilitychange", handleVisibility);
});

onUnmounted(() => {
    document.removeEventListener("visibilitychange", handleVisibility);
    stopSocket();
});
</script>
