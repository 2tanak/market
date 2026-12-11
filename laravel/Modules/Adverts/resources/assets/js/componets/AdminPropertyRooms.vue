<template>
    <div class="admin-rooms-entry">
        <div class="admin-rooms-links">
            <a href="#" class="admin-rooms-link" @click.prevent="openCreateModal">
                + Создать тип жилья и комнаты
            </a>

            <a
                v-if="items.length"
                href="#"
                class="admin-rooms-link admin-rooms-link--saved"
                @click.prevent="isSavedModalOpen = true"
            >
                Сохранённые типы ({{ items.length }})
            </a>
        </div>

        <!-- Скрытые поля для отправки сохранённых типов и комнат вместе с основной формой -->
        <div v-for="(item, typeIndex) in items" :key="typeIndex">
            <input
                v-if="item.id"
                type="hidden"
                :name="`property_types[${typeIndex}][id]`"
                :value="item.id"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][room_type_id]`"
                :value="item.room_type_id"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][num]`"
                :value="item.num"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][persons]`"
                :value="item.persons"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][price]`"
                :value="item.price"
            />

            <template v-for="(room, roomIndex) in item.rooms" :key="roomIndex">
                <input
                    v-if="room.id"
                    type="hidden"
                    :name="`property_types[${typeIndex}][rooms][${roomIndex}][id]`"
                    :value="room.id"
                />
                <input
                    type="hidden"
                    :name="`property_types[${typeIndex}][rooms][${roomIndex}][name]`"
                    :value="room.name"
                />
                <input
                    type="hidden"
                    :name="`property_types[${typeIndex}][rooms][${roomIndex}][num]`"
                    :value="room.num"
                />
                <input
                    type="hidden"
                    :name="`property_types[${typeIndex}][rooms][${roomIndex}][persons]`"
                    :value="room.persons"
                />
                <input
                    type="hidden"
                    :name="`property_types[${typeIndex}][rooms][${roomIndex}][price]`"
                    :value="room.price"
                />
            </template>
        </div>

        <!-- Модалка создания / редактирования одного типа жилья и его комнат -->
        <div
            v-if="isEditorOpen"
            class="admin-rooms-modal-overlay"
            @click.self="closeEditor"
        >
            <div class="admin-rooms-modal">
                <div class="admin-rooms-builder">
                    <div class="builder-header">
                        <h3>{{ editingIndex === null ? 'Создать тип жилья и комнаты' : 'Редактировать тип жилья' }}</h3>
                        <button type="button" class="btn-close-modal" @click="closeEditor">×</button>
                    </div>

                    <div class="type-card">
                        <div class="type-row">
                            <div class="field">
                                <label>Тип (напр. Дом)</label>
                                <select v-model="draft.room_type_id">
                                    <option value="">Выберите тип</option>
                                    <option
                                        v-for="roomType in roomTypes"
                                        :key="roomType.id"
                                        :value="roomType.id"
                                    >
                                        {{ roomType.name }}
                                    </option>
                                </select>
                            </div>

                            <div class="field field-sm">
                                <label>Кол-во</label>
                                <input v-model.number="draft.num" type="number" min="0" />
                            </div>

                            <div class="field field-sm">
                                <label>Человек</label>
                                <input v-model.number="draft.persons" type="number" min="1" />
                            </div>

                            <div class="field field-md">
                                <label>Цена</label>
                                <input v-model.number="draft.price" type="number" min="0" />
                            </div>

                            <div class="row-actions">
                                <button type="button" class="btn-add-room" @click="addDraftRoom">+ Добавить комнату</button>
                            </div>
                        </div>

                        <div v-if="draft.rooms.length" class="rooms-list">
                            <div
                                v-for="(room, roomIndex) in draft.rooms"
                                :key="roomIndex"
                                class="room-row"
                            >
                                <div class="field">
                                    <label>Комната (напр. Спальня 1)</label>
                                    <input v-model="room.name" type="text" />
                                </div>

                                <div class="field field-sm">
                                    <label>Кол-во</label>
                                    <input v-model.number="room.num" type="number" min="1" />
                                </div>

                                <div class="field field-sm">
                                    <label>Мест</label>
                                    <input v-model.number="room.persons" type="number" min="1" />
                                </div>

                                <div class="field field-md">
                                    <label>Цена</label>
                                    <input v-model.number="room.price" type="number" min="0" />
                                </div>

                                <div class="row-actions">
                                    <button type="button" @click="duplicateDraftRoom(roomIndex)">
                                        Копия
                                    </button>
                                    <button
                                        type="button"
                                        class="danger"
                                        @click="removeDraftRoom(roomIndex)"
                                    >
                                        Удалить
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-cancel" @click="closeEditor">Отмена</button>
                        <button type="button" class="btn-add-type" @click="saveDraft">Сохранить</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Модалка сохранённых типов -->
        <div
            v-if="isSavedModalOpen"
            class="admin-rooms-modal-overlay"
            @click.self="isSavedModalOpen = false"
        >
            <div class="admin-rooms-modal">
                <div class="admin-rooms-builder">
                    <div class="builder-header">
                        <h3>Сохранённые типы ({{ items.length }})</h3>
                        <button type="button" class="btn-close-modal" @click="isSavedModalOpen = false">×</button>
                    </div>

                    <div v-if="!items.length" class="empty-state">
                        Сохранённых типов пока нет.
                    </div>

                    <div
                        v-for="(item, typeIndex) in items"
                        :key="typeIndex"
                        class="saved-type-row"
                    >
                        <div class="saved-type-info">
                            <strong>{{ getRoomTypeName(item.room_type_id) }}</strong>
                            <span>Кол-во: {{ item.num }} · Чел: {{ item.persons }} · Цена: {{ item.price }}</span>
                            <small>Комнат: {{ item.rooms.length }}</small>
                        </div>
                        <div class="row-actions">
                            <button type="button" @click="openEditModal(typeIndex)">Изменить</button>
                            <button type="button" class="danger" @click="removePropertyType(typeIndex)">
                                Удалить
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    roomTypes: {
        type: Array,
        default: () => [],
    },
});

const items = ref(props.modelValue);
const isEditorOpen = ref(false);
const isSavedModalOpen = ref(false);
const editingIndex = ref(null);
const draft = ref(null);

const createEmptyRoom = () => ({
    id: null,
    name: '',
    description: '',
    num: 1,
    persons: 1,
    price: 0,
});

const createEmptyType = () => ({
    id: null,
    room_type_id: '',
    num: 1,
    persons: 1,
    price: 0,
    rooms: [createEmptyRoom()],
});

const openCreateModal = () => {
    editingIndex.value = null;
    draft.value = createEmptyType();
    isEditorOpen.value = true;
};

const openEditModal = (index) => {
    const item = items.value[index];
    editingIndex.value = index;
    draft.value = {
        ...item,
        rooms: item.rooms.map((room) => ({ ...room })),
    };
    isSavedModalOpen.value = false;
    isEditorOpen.value = true;
};

const closeEditor = () => {
    isEditorOpen.value = false;
    draft.value = null;
    editingIndex.value = null;
};

const saveDraft = () => {
    const saved = {
        ...draft.value,
        rooms: draft.value.rooms.map((room) => ({ ...room })),
    };

    if (editingIndex.value === null) {
        items.value.push(saved);
    } else {
        items.value[editingIndex.value] = saved;
    }

    closeEditor();
};

const addDraftRoom = () => {
    draft.value.rooms.push(createEmptyRoom());
};

const duplicateDraftRoom = (roomIndex) => {
    const room = draft.value.rooms[roomIndex];
    draft.value.rooms.splice(roomIndex + 1, 0, { ...room, id: null });
};

const removeDraftRoom = (roomIndex) => {
    draft.value.rooms.splice(roomIndex, 1);
};

const removePropertyType = (typeIndex) => {
    items.value.splice(typeIndex, 1);
};

const getRoomTypeName = (roomTypeId) => {
    const found = props.roomTypes.find((rt) => rt.id === Number(roomTypeId));
    return found ? found.name : 'Тип не выбран';
};
</script>
