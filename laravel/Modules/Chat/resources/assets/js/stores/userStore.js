import { defineStore } from 'pinia';
import axios from 'axios';

export default defineStore('user', {
  state: () => ({
    selectedUser: null,
    authUser: null,
    totalUnread: 0,
    user: null,
    user_partner: null,
    users: [],
    loading: false,
    currentPage: 1,
    hasMore: false,
  }),
  actions: {
    async fetchUsers(page = 1, listingId = null) {
      this.loading = true;
      try {
        const response = await axios.get('/api/users', {
          params: {
            page: page,
            ...(listingId ? { listing_id: listingId } : {}),
          },
          headers: {
            'Accept': 'application/json',
          },
        });

        if (response.data && response.data.success !== false) {
          const newUsers = response.data.data;
          const pagination = response.data.pagination;

          if (page === 1) {
            this.setUsers(newUsers);
          } else {
            this.setUsers([...this.users, ...newUsers]);
          }

          this.currentPage = pagination.page || page;
          this.hasMore = pagination.has_more || false;
        }
      } catch (error) {
        console.error('Ошибка при загрузке списка чатов:', error);
      } finally {

        this.loading = false;
        if (this.users.length > 0 && this.user_partner?.id) {
          const indexUser = this.users.findIndex(u => {
            const sameUser = Number(u.id) === Number(this.user_partner.id);
            if (this.user_partner.listing_id) {
              return sameUser && Number(u.listing_id) === Number(this.user_partner.listing_id);
            }
            return sameUser;
          });
          if (indexUser !== -1) {
            this.user_partner = this.users[indexUser];
          }
        }

      }
    },

    setUser(p) {
      if (p && p.typing === undefined) {
        p.typing = false;
      }
      this.user_partner = p;
    },
    setUsers(users) {
      if (Array.isArray(users)) {
        const prevMap = new Map(this.users.map(u => [Number(u.id), u]));
        users.forEach(u => {
          if (!u) return;
          const prev =
            prevMap.get(Number(u.id)) ||
            (Number(this.user_partner?.id) === Number(u.id) ? this.user_partner : null);
          if (u.typing === undefined) {
            u.typing = Boolean(prev?.typing ?? false);
          }
        });
      }
      this.users = users;
    },
    setSelectedUser(user) {
      this.selectedUser = user;
    },
    setAuthUser(user) {
      this.authUser = user;
    },
    setTotalUnreadPlus(param) {
      this.totalUnread += param;
    },
    updateUserUnread(msg) {
      const { message, sender, chat_id, listing_id, listing_title } = msg;
      const existingUser = this.users.find(u => Number(u.chat_id) === Number(chat_id));

      if (existingUser) {
        const updatedUser = {
          ...existingUser,
          unread_count: (existingUser.unread_count || 0) + 1,
          last_message: message,
        };
        this.users = [
          updatedUser,
          ...this.users.filter(u => Number(u.chat_id) !== Number(chat_id)),
        ];
        if (Number(this.user_partner?.chat_id) === Number(chat_id)) {
          this.user_partner = updatedUser;
        }
      } else {
        const newEntry = {
          ...sender,
          ...(chat_id ? { chat_id } : {}),
          ...(listing_id ? { listing_id } : {}),
          ...(listing_title ? { listing_title } : {}),
          unread_count: 1,
          last_message: message,
        };
        this.users = [newEntry, ...this.users];
      }
    },
    updateUserOnlineStatus(data) {
      const { userId, status } = data;
      this.users.forEach(u => {
        if (Number(u.id) === Number(userId)) {
          u.online = status;
          if (status === 'offline') {
            u.typing = false;
          }
        }
      });
      if (this.user_partner && Number(this.user_partner.id) === Number(userId)) {
        this.user_partner.online = status;
        if (status === 'offline') {
          this.user_partner.typing = false;
        }
      }
    },
    updateUserLastMessage(partnerId, lastMessage, chatId = null) {
      const indexUser = this.users.findIndex(u => {
        if (chatId) {
          return Number(u.chat_id) === Number(chatId);
        }
        //return Number(u.id) === Number(partnerId);
      });

      if (indexUser !== -1) {
        const existingUser = this.users[indexUser];
        existingUser.last_message = lastMessage;
        if (!existingUser.chat_id && chatId) {
          existingUser.chat_id = chatId;
        }

        this.users = [
          existingUser,
          ...this.users.filter((_, idx) => idx !== indexUser),
        ];

        if (Number(this.user_partner?.id) === Number(partnerId)) {
          this.user_partner = existingUser;
        }
      } else if (Number(this.user_partner?.id) === Number(partnerId)) {
        const newEntry = {
          ...this.user_partner,
          ...(chatId ? { chat_id: chatId } : {}),
          last_message: lastMessage,
        };
        this.users = [newEntry, ...this.users];
        this.user_partner = this.users[0];
      }
    },
    resetUnread(receiverId) {

      const indexUser = this.users.findIndex(u => u.id === receiverId);

      if (indexUser !== -1) {
        const user = this.users[indexUser];

        // 1. Если были непрочитанные — чистим счетчики
        if (user.unread_count > 0) {
          /*
              state.totalUnread = Math.max(
                0,state.totalUnread - user.unread_count,
              );
          */
          user.unread_count = 0; // Обнулили прямо в стейте
        }

        // 2. ОДИН ПРОХОД: Разделяем всех по двум корзинам
        const active = [];
        const inactive = [];

        this.users.forEach(u => {
          if (u.unread_count > 0) {
            active.push(u);
          } else {
            inactive.push(u);
          }
        });


        this.users = [...active, ...inactive];
      }
    },
    updateUserTypingStatus(payload) {
      const { userId, status } = payload || {};
      const isTyping = Boolean(status);

      const indexUser = this.users.findIndex(u => Number(u.id) === Number(userId));
      if (indexUser !== -1) {
        this.users[indexUser].typing = isTyping;
      }

      if (this.user_partner && Number(this.user_partner.id) === Number(userId)) {
        this.user_partner.typing = isTyping;
      }
    },
  }
});
