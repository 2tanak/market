import { defineStore } from 'pinia';
import axios from 'axios';
import {
  updateUserUnread as applyUserUnread,
  resetUnread as applyResetUnread,
  updateUserTypingStatus as applyUserTypingStatus,
  updateUserLastMessage as applyUserLastMessage,
} from './components/user.js';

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
      const { users, userPartner } = applyUserUnread(this.users, msg, this.user_partner);
      this.users = users;
      this.user_partner = userPartner;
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
      const { users, userPartner } = applyUserLastMessage(
        this.users,
        { partnerId, lastMessage, chatId },
        this.user_partner
      );
      this.users = users;
      this.user_partner = userPartner;
    },
    resetUnread(chatId) {
      const { users, totalUnread } = applyResetUnread(this.users, chatId, this.totalUnread);
      this.users = users;
      this.totalUnread = totalUnread;
      if (this.user_partner && Number(this.user_partner.chat_id) === Number(chatId)) {
        this.user_partner.unread_count = 0;
      }
    },
    updateUserTypingStatus(payload) {
      const { users, userPartner } = applyUserTypingStatus(
        this.users,
        payload,
        this.user_partner
      );
      this.users = users;
      this.user_partner = userPartner;
    },
  }
});
