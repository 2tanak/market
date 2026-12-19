import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import axios from 'axios';
import AdminPropertyRooms from '@modules/Adverts/resources/assets/js/componets/AdminPropertyRooms.vue';

vi.mock('axios', () => ({
    default: {
        post: vi.fn(),
        delete: vi.fn(),
    },
}));

describe('AdminPropertyRooms.vue — слайдер дочернего объявления', () => {
    const roomTypes = [
        { id: 1, name: 'Дом', slug: 'dom' },
        { id: 2, name: 'Коттедж', slug: 'kottedzh' },
    ];

    beforeEach(() => {
        vi.clearAllMocks();
        globalThis.URL.createObjectURL = vi.fn((file) => `blob:mock/${file.name}`);
        globalThis.confirm = vi.fn(() => true);
    });

    it('загружает выбранные картинки и заполняет скрытые инпуты property_types[0][slider_images][]', async () => {
        axios.post
            .mockResolvedValueOnce({ data: { success: true, filename: 'temp/sliders/img_1.jpg' } })
            .mockResolvedValueOnce({ data: { success: true, filename: 'temp/sliders/img_2.jpg' } });

        const wrapper = mount(AdminPropertyRooms, {
            props: {
                modelValue: [],
                roomTypes,
            },
        });

        // Открываем модалку создания дочернего объявления
        await wrapper.find('.admin-rooms-link').trigger('click');

        // Заполняем поля дочернего объявления
        await wrapper.find('.type-row select').setValue('1');
        await wrapper.find('.type-row input[type="text"]').setValue('Дом у озера');
        await wrapper.find('.type-row textarea').setValue('Описание дома');

        // Выбираем 2 картинки в input[type="file"]
        const file1 = new File(['img-bytes-1'], 'photo1.jpg', { type: 'image/jpeg' });
        const file2 = new File(['img-bytes-2'], 'photo2.jpg', { type: 'image/jpeg' });
        const fileInput = wrapper.find('input[type="file"]');

        Object.defineProperty(fileInput.element, 'files', {
            value: [file1, file2],
            configurable: true,
        });
        await fileInput.trigger('change');
        await flushPromises();

        // Проверяем 2 вызова загрузки и отображение превью без лоадера
        expect(axios.post).toHaveBeenCalledTimes(2);
        expect(axios.post).toHaveBeenNthCalledWith(1, '/admin/slider/image-upload', expect.any(FormData));
        expect(axios.post).toHaveBeenNthCalledWith(2, '/admin/slider/image-upload', expect.any(FormData));
        expect(wrapper.findAll('.olx-card')).toHaveLength(2);
        expect(wrapper.findAll('.olx-loader')).toHaveLength(0);

        // Сохраняем дочернее объявление в список формы
        await wrapper.find('.modal-footer .btn-add-type').trigger('click');

        // Проверяем, что скрытые поля property_types[0][slider_images][] заполнены корректно
        const hiddenSliderInputs = wrapper.findAll('input[name="property_types[0][slider_images][]"]');
        expect(hiddenSliderInputs).toHaveLength(2);
        expect(hiddenSliderInputs.map((i) => i.element.value)).toEqual([
            'temp/sliders/img_1.jpg',
            'temp/sliders/img_2.jpg',
        ]);
    });

    it('удаляет временную картинку крестиком до сохранения формы', async () => {
        axios.post
            .mockResolvedValueOnce({ data: { success: true, filename: 'temp/sliders/keep.jpg' } })
            .mockResolvedValueOnce({ data: { success: true, filename: 'temp/sliders/drop.jpg' } });

        const wrapper = mount(AdminPropertyRooms, {
            props: {
                modelValue: [],
                roomTypes,
            },
        });

        await wrapper.find('.admin-rooms-link').trigger('click');

        const fileInput = wrapper.find('input[type="file"]');
        Object.defineProperty(fileInput.element, 'files', {
            value: [
                new File(['1'], 'keep.jpg', { type: 'image/jpeg' }),
                new File(['2'], 'drop.jpg', { type: 'image/jpeg' }),
            ],
            configurable: true,
        });
        await fileInput.trigger('change');
        await flushPromises();

        expect(wrapper.findAll('.olx-card')).toHaveLength(2);

        // Удаляем вторую временную картинку крестиком
        await wrapper.findAll('.olx-card .olx-delete-btn')[1].trigger('click');
        expect(wrapper.findAll('.olx-card')).toHaveLength(1);

        await wrapper.find('.modal-footer .btn-add-type').trigger('click');

        const hiddenSliderInputs = wrapper.findAll('input[name="property_types[0][slider_images][]"]');
        expect(hiddenSliderInputs).toHaveLength(1);
        expect(hiddenSliderInputs[0].element.value).toBe('temp/sliders/keep.jpg');
    });

    it('рендерит existing_slider_images[] и удаляет сохранённую картинку через DELETE /admin/slider/image-delete/{id}', async () => {
        axios.delete.mockResolvedValueOnce({ data: { success: true } });

        const wrapper = mount(AdminPropertyRooms, {
            props: {
                modelValue: [
                    {
                        id: 15,
                        room_type_id: 2,
                        title: 'Коттедж VIP',
                        description: 'С видом на горы',
                        price: 45000,
                        files: [
                            { id: 101, url: '/storage/uploads/101_web.webp' },
                            { id: 102, url: '/storage/uploads/102_web.webp' },
                        ],
                        rooms: [
                            { id: 5, name: 'Спальня', num: 1, persons: 2, price: 15000 },
                        ],
                    },
                ],
                roomTypes,
            },
        });

        // Исходно оба ID присутствуют в скрытых полях existing_slider_images[]
        let existingInputs = wrapper.findAll('input[name="property_types[0][existing_slider_images][]"]');
        expect(existingInputs.map((i) => i.element.value)).toEqual(['101', '102']);

        // Открываем «Сохранённые типы (1)» -> «Изменить»
        await wrapper.find('.admin-rooms-link--saved').trigger('click');
        await wrapper.find('.saved-type-row .row-actions button').trigger('click');

        expect(wrapper.findAll('.olx-card')).toHaveLength(2);

        // Кликаем крестик на первом сохранённом фото (id=101)
        await wrapper.findAll('.olx-card .olx-delete-btn')[0].trigger('click');
        await flushPromises();

        expect(axios.delete).toHaveBeenCalledWith('/admin/slider/image-delete/101');
        expect(wrapper.findAll('.olx-card')).toHaveLength(1);

        existingInputs = wrapper.findAll('input[name="property_types[0][existing_slider_images][]"]');
        expect(existingInputs.map((i) => i.element.value)).toEqual(['102']);
    });
});
