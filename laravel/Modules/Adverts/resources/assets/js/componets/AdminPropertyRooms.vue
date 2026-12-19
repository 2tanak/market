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
                :name="`property_types[${typeIndex}][title]`"
                :value="item.title"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][description]`"
                :value="item.description"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][price]`"
                :value="item.price"
            />

            <input
                v-for="file in item.files || []"
                :key="`file-${file.id}`"
                type="hidden"
                :name="`property_types[${typeIndex}][existing_slider_images][]`"
                :value="file.id"
            />
            <input
                v-for="(img, imgIndex) in item.slider_images || []"
                :key="`new-${imgIndex}`"
                type="hidden"
                :name="`property_types[${typeIndex}][slider_images][]`"
                :value="img.filename"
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

                            <div class="field">
                                <label>Заголовок (title)</label>
                                <input v-model="draft.title" type="text" placeholder="Название..." />
                            </div>

                            <div class="field field-md">
                                <label>Цена</label>
                                <input v-model.number="draft.price" type="number" min="0" />
                            </div>

                            <div class="field field-full">
                                <label>Описание (description)</label>
                                <textarea v-model="draft.description" rows="3" placeholder="Описание..."></textarea>
                            </div>

                            <div class="field field-full">
                                <label>Фотографии дочернего объявления</label>
                                <div
                                    class="olx-drop-zone"
                                    @click="childFileInput.click()"
                                    @dragover.prevent
                                    @drop.prevent="onChildFilesDrop"
                                >
                                    <div class="olx-main-text">
                                        <span class="olx-link-text">Выберите фотографии</span> или перетащите их сюда
                                    </div>
                                    <p class="olx-sub-text">JPEG, PNG, WEBP (301x301)</p>
                                    <input
                                        ref="childFileInput"
                                        type="file"
                                        multiple
                                        accept="image/*"
                                        style="display: none !important;"
                                        @change="onChildFilesChange"
                                    />
                                </div>

                                <div v-if="draft.files.length || draft.slider_images.length" class="olx-preview-grid">
                                    <div v-for="(file, fileIndex) in draft.files" :key="`saved-${file.id}`" class="olx-card">
                                        <div class="olx-img-wrapper">
                                            <img :src="file.url" />
                                            <button type="button" class="olx-delete-btn" @click.stop="removeSavedChildPhoto(fileIndex)">✕</button>
                                        </div>
                                    </div>

                                    <div v-for="(img, imgIndex) in draft.slider_images" :key="`temp-${imgIndex}`" class="olx-card">
                                        <div class="olx-img-wrapper">
                                            <img :src="img.previewUrl" :class="{ loading: img.loading }" />
                                            <div v-if="img.loading" class="olx-loader">
                                                <div class="olx-loader-text">Загрузка</div>
                                            </div>
                                            <button type="button" class="olx-delete-btn" @click.stop="removeTempChildPhoto(imgIndex)">✕</button>
                                        </div>
                                    </div>
                                </div>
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
                            <strong>{{ item.title || getRoomTypeName(item.room_type_id) }}</strong>
                            <span>{{ getRoomTypeName(item.room_type_id) }} · Цена: {{ item.price }}</span>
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
import axios from 'axios';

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
const childFileInput = ref(null);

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
    title: '',
    description: '',
    price: 0,
    files: [],
    slider_images: [],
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
        files: (item.files || []).map((file) => ({ ...file })),
        slider_images: (item.slider_images || []).map((img) => ({ ...img })),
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
        files: draft.value.files.map((file) => ({ ...file })),
        slider_images: draft.value.slider_images.filter((img) => img.filename).map((img) => ({ ...img })),
        rooms: draft.value.rooms.map((room) => ({ ...room })),
    };

    if (editingIndex.value === null) {
        items.value.push(saved);
    } else {
        items.value[editingIndex.value] = saved;
    }

    closeEditor();
};

const uploadChildFiles = (fileList) => {
    Array.from(fileList).forEach(async (file) => {
        if (!file.type.startsWith('image/')) return;

        draft.value.slider_images.push({
            filename: '',
            previewUrl: URL.createObjectURL(file),
            loading: true,
        });
        const reactiveEntry = draft.value.slider_images[draft.value.slider_images.length - 1];

        const formData = new FormData();
        formData.append('file', file);

        try {
            const { data } = await axios.post('/admin/slider/image-upload', formData);
            reactiveEntry.filename = data.filename;
            reactiveEntry.loading = false;
        } catch {
            const idx = draft.value.slider_images.indexOf(reactiveEntry);
            if (idx !== -1) draft.value.slider_images.splice(idx, 1);
        }
    });
};

const onChildFilesChange = (event) => {
    uploadChildFiles(event.target.files);
    event.target.value = '';
};

const onChildFilesDrop = (event) => {
    uploadChildFiles(event.dataTransfer.files);
};

const removeTempChildPhoto = (imgIndex) => {
    draft.value.slider_images.splice(imgIndex, 1);
};

const removeSavedChildPhoto = async (fileIndex) => {
    const file = draft.value.files[fileIndex];
    if (!confirm('Удалить это изображение безвозвратно?')) return;

    await axios.delete(`/admin/slider/image-delete/${file.id}`);

    if (editingIndex.value !== null && items.value[editingIndex.value].files) {
        items.value[editingIndex.value].files = items.value[editingIndex.value].files.filter(
            (f) => f.id !== file.id
        );
    }

    draft.value.files.splice(fileIndex, 1);
};

const addDraftRoom = () => {
    draft.value.rooms.push(createEmptyRoom());
};

const duplicateDraftRoom = (roomIndex) => {
    const room = draft.value.rooms[roomIndex];
    draft.value.rooms.splice(roomIndex + 1, 0, { ...room, id: null });
};

const removeDraftRoom = async (roomIndex) => {
    const room = draft.value.rooms[roomIndex];

    if (room.id) {
        await axios.delete(`/admin/nedvijimost/rooms/${room.id}`);

        if (editingIndex.value !== null) {
            items.value[editingIndex.value].rooms = items.value[editingIndex.value].rooms.filter(
                (r) => r.id !== room.id
            );
        }
    }

    draft.value.rooms.splice(roomIndex, 1);
};

const removePropertyType = async (typeIndex) => {
    const item = items.value[typeIndex];

    if (item.id) {
        await axios.delete(`/admin/nedvijimost/${item.id}`);
    }

    items.value.splice(typeIndex, 1);
};

const getRoomTypeName = (roomTypeId) => {
    const found = props.roomTypes.find((rt) => rt.id === Number(roomTypeId));
    return found ? found.name : 'Тип не выбран';
};
</script>
