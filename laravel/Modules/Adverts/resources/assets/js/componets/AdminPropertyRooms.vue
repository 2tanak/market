<template>
    <div class="admin-rooms-builder">
        <div class="builder-header">
            <h3>Типы размещения и комнаты</h3>
            <button type="button" class="btn-add-type" @click="addPropertyType">
                + Добавить тип
            </button>
        </div>

        <div v-if="!items.length" class="empty-state">
            Типы размещения ещё не добавлены. Нажмите «+ Добавить тип».
        </div>

        <div
            v-for="(item, typeIndex) in items"
            :key="typeIndex"
            class="type-card"
        >
            <input
                v-if="item.id"
                type="hidden"
                :name="`property_types[${typeIndex}][id]`"
                :value="item.id"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][name]`"
                :value="item.name || ''"
            />

            <!-- Строка самого типа -->
            <div class="type-row">
                <div class="field">
                    <label>Тип (напр. Дом)</label>
                    <select
                        :name="`property_types[${typeIndex}][room_type_id]`"
                        :value="item.room_type_id ?? ''"
                        @change="updateRoomType(typeIndex, $event.target.value)"
                    >
                        <option value="">Выберите тип</option>
                        <option
                            v-for="roomType in roomTypes"
                            :key="roomType.id || roomType.name"
                            :value="roomType.id"
                        >
                            {{ roomType.name }}
                        </option>
                    </select>
                </div>

                <div class="field field-sm">
                    <label>Кол-во</label>
                    <input
                        type="number"
                        min="0"
                        :name="`property_types[${typeIndex}][num]`"
                        :value="item.num"
                        @input="updateTypeField(typeIndex, 'num', Number($event.target.value))"
                    />
                </div>

                <div class="field field-sm">
                    <label>Человек</label>
                    <input
                        type="number"
                        min="1"
                        :name="`property_types[${typeIndex}][persons]`"
                        :value="item.persons"
                        @input="updateTypeField(typeIndex, 'persons', Number($event.target.value))"
                    />
                </div>

                <div class="field field-md">
                    <label>Цена</label>
                    <input
                        type="number"
                        min="0"
                        :name="`property_types[${typeIndex}][price]`"
                        :value="item.price"
                        @input="updateTypeField(typeIndex, 'price', Number($event.target.value))"
                    />
                </div>

                <div class="row-actions">
                    <button type="button" @click="addRoom(typeIndex)">+ Комната</button>
                    <button type="button" @click="duplicatePropertyType(typeIndex)">Копия</button>
                    <button type="button" class="danger" @click="removePropertyType(typeIndex)">
                        Удалить
                    </button>
                </div>
            </div>

            <!-- Вложенные комнаты внутри выбранного типа -->
            <div v-if="item.rooms && item.rooms.length" class="rooms-list">
                <div
                    v-for="(room, roomIndex) in item.rooms"
                    :key="roomIndex"
                    class="room-row"
                >
                    <input
                        v-if="room.id"
                        type="hidden"
                        :name="`property_types[${typeIndex}][rooms][${roomIndex}][id]`"
                        :value="room.id"
                    />

                    <div class="field">
                        <label>Комната (напр. Спальня 1)</label>
                        <input
                            type="text"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][name]`"
                            :value="room.name"
                            @input="updateRoomField(typeIndex, roomIndex, 'name', $event.target.value)"
                        />
                    </div>

                    <div class="field field-sm">
                        <label>Кол-во</label>
                        <input
                            type="number"
                            min="1"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][num]`"
                            :value="room.num"
                            @input="updateRoomField(typeIndex, roomIndex, 'num', Number($event.target.value))"
                        />
                    </div>

                    <div class="field field-sm">
                        <label>Мест</label>
                        <input
                            type="number"
                            min="1"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][persons]`"
                            :value="room.persons"
                            @input="updateRoomField(typeIndex, roomIndex, 'persons', Number($event.target.value))"
                        />
                    </div>

                    <div class="field field-md">
                        <label>Цена</label>
                        <input
                            type="number"
                            min="0"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][price]`"
                            :value="room.price"
                            @input="updateRoomField(typeIndex, roomIndex, 'price', Number($event.target.value))"
                        />
                    </div>

                    <div class="row-actions">
                        <button type="button" @click="duplicateRoom(typeIndex, roomIndex)">
                            Копия
                        </button>
                        <button
                            type="button"
                            class="danger"
                            @click="removeRoom(typeIndex, roomIndex)"
                        >
                            Удалить
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';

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

const emit = defineEmits(['update:modelValue']);

const normalizeList = (source) => {
    if (!Array.isArray(source)) {
        return [];
    }

    return source.map((item) => {
        const matchedType =
            props.roomTypes.find((rt) => Number(rt.id) === Number(item?.room_type_id)) ||
            props.roomTypes.find((rt) => rt.name && rt.name === item?.name) ||
            null;

        const rooms = Array.isArray(item?.rooms)
            ? item.rooms.map((room) => ({
                  id: room?.id ?? null,
                  name: room?.name ?? '',
                  description: room?.description ?? '',
                  num: Number(room?.num ?? 1),
                  persons: Number(room?.persons ?? 1),
                  price: Number(room?.price ?? 0),
              }))
            : [];

        return {
            id: item?.id ?? null,
            room_type_id: matchedType ? Number(matchedType.id) : item?.room_type_id ?? null,
            name: matchedType ? matchedType.name : item?.name ?? '',
            num: Number(item?.num ?? 1),
            persons: Number(item?.persons ?? 1),
            price: Number(item?.price ?? 0),
            rooms,
        };
    });
};

const items = ref(normalizeList(props.modelValue));

watch(
    () => props.modelValue,
    (nextVal) => {
        items.value = normalizeList(nextVal);
    },
    { deep: true }
);

const cloneList = () => JSON.parse(JSON.stringify(items.value || []));

const commitList = (nextList) => {
    items.value = nextList;
    emit('update:modelValue', nextList);
};

const addPropertyType = () => {
    const list = cloneList();
    list.push({
        id: null,
        room_type_id: null,
        name: '',
        num: 1,
        persons: 1,
        price: 0,
        rooms: [],
    });
    commitList(list);
};

const duplicatePropertyType = (typeIndex) => {
    const list = cloneList();
    if (!list[typeIndex]) return;
    const copy = JSON.parse(JSON.stringify(list[typeIndex]));
    copy.id = null;
    if (Array.isArray(copy.rooms)) {
        copy.rooms = copy.rooms.map((room) => ({ ...room, id: null }));
    }
    list.splice(typeIndex + 1, 0, copy);
    commitList(list);
};

const removePropertyType = (typeIndex) => {
    const list = cloneList();
    list.splice(typeIndex, 1);
    commitList(list);
};

const updateRoomType = (typeIndex, rawValue) => {
    const list = cloneList();
    if (!list[typeIndex]) return;
    const roomTypeId = rawValue === '' || rawValue === null ? null : Number(rawValue);
    const matched = props.roomTypes.find((rt) => Number(rt.id) === roomTypeId) || null;
    list[typeIndex].room_type_id = roomTypeId;
    list[typeIndex].name = matched ? matched.name : '';
    commitList(list);
};

const updateTypeField = (typeIndex, field, val) => {
    const list = cloneList();
    if (!list[typeIndex]) return;
    list[typeIndex][field] = val;
    commitList(list);
};

const addRoom = (typeIndex) => {
    const list = cloneList();
    if (!list[typeIndex]) return;
    if (!Array.isArray(list[typeIndex].rooms)) {
        list[typeIndex].rooms = [];
    }
    list[typeIndex].rooms.push({
        id: null,
        name: '',
        description: '',
        num: 1,
        persons: 1,
        price: 0,
    });
    commitList(list);
};

const duplicateRoom = (typeIndex, roomIndex) => {
    const list = cloneList();
    const rooms = list[typeIndex] && list[typeIndex].rooms;
    if (!rooms || !rooms[roomIndex]) return;
    const copy = JSON.parse(JSON.stringify(rooms[roomIndex]));
    copy.id = null;
    rooms.splice(roomIndex + 1, 0, copy);
    commitList(list);
};

const removeRoom = (typeIndex, roomIndex) => {
    const list = cloneList();
    const rooms = list[typeIndex] && list[typeIndex].rooms;
    if (!rooms) return;
    rooms.splice(roomIndex, 1);
    commitList(list);
};

const updateRoomField = (typeIndex, roomIndex, field, val) => {
    const list = cloneList();
    const room = list[typeIndex] && list[typeIndex].rooms && list[typeIndex].rooms[roomIndex];
    if (!room) return;
    room[field] = val;
    commitList(list);
};
</script>

<style lang="scss" scoped>
.admin-rooms-builder {
    border: 1px solid #e2e6ec;
    border-radius: 8px;
    padding: 16px;
    background: #fff;

    .builder-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 14px;

        h3 {
            margin: 0;
            font-size: 16px;
        }
    }

    .empty-state {
        padding: 16px;
        text-align: center;
        color: #6b7280;
        background: #f9fafb;
        border-radius: 6px;
    }

    .type-card {
        border: 1px solid #d1d5db;
        border-radius: 6px;
        padding: 12px;
        margin-bottom: 12px;
        background: #fcfcfd;
    }

    .type-row,
    .room-row {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: flex-end;
    }

    .rooms-list {
        margin-top: 12px;
        padding-top: 12px;
        padding-left: 16px;
        border-left: 2px solid #cbd5e1;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .field {
        display: flex;
        flex-direction: column;
        flex: 1 1 160px;

        label {
            font-size: 12px;
            color: #4b5563;
            margin-bottom: 4px;
        }

        input,
        select {
            height: 34px;
            padding: 0 8px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
        }
    }

    .field-sm {
        flex: 0 0 80px;
    }

    .field-md {
        flex: 0 0 110px;
    }

    .row-actions {
        display: flex;
        gap: 6px;

        button {
            height: 34px;
            padding: 0 10px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            background: #fff;
            cursor: pointer;

            &.danger {
                color: #b91c1c;
                border-color: #fca5a5;
            }
        }
    }

    .btn-add-type {
        height: 34px;
        padding: 0 12px;
        border: none;
        border-radius: 4px;
        background: #2563eb;
        color: #fff;
        cursor: pointer;
    }
}
</style>
