import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import FullCalendar from '@fullcalendar/vue3';
import type { CalendarOptions } from '@fullcalendar/vue3';
import { trackFilter } from '@/utils/analytics';
import BookingCalendar from '../../resources/js/components/BookingCalendar.vue';
import Index from '../../resources/js/pages/VenueBookings/Index.vue';
import type { BookableResource } from '../../resources/js/types/bookings';

vi.mock('@/utils/analytics', () => ({ trackFilter: vi.fn(), trackUsage: vi.fn() }));

const SPACE_ID = '0b9d7c4e-6a53-4f6a-9d58-1f1f3f0b8a11';
const OTHER_ID = '7c1e2a90-35d4-4d8e-a1f5-5b8d7e3c9f22';

function space(id: string, slug: string): BookableResource {
    return { id, slug, name: slug } as BookableResource;
}

beforeEach(() => {
    vi.mocked(trackFilter).mockClear();
    vi.stubGlobal(
        'fetch',
        vi.fn(() => Promise.resolve(new Response('[]', { status: 200 })))
    );
});

afterEach(() => {
    vi.unstubAllGlobals();
});

function mountPage(): ReturnType<typeof mount> {
    return mount(Index, {
        props: {
            resources: [space(SPACE_ID, 'sala-grande'), space(OTHER_ID, 'sala-pequena')],
            selectedResourceId: SPACE_ID,
            today: '2026-11-07',
        },
        global: { stubs: { BookingCalendar: true, ResourceDetails: true } },
    });
}

describe('the space filter', () => {
    it('sends the slug of the chosen space, never its id', async () => {
        const wrapper = mountPage();

        wrapper.findComponent({ name: 'ResourceSelector' }).vm.$emit('select', OTHER_ID);

        expect(trackFilter).toHaveBeenCalledExactlyOnceWith('space', 'sala-pequena');
        expect(JSON.stringify(vi.mocked(trackFilter).mock.calls)).not.toContain(OTHER_ID);
    });

    it('sends nothing when the space chosen is the one already shown', () => {
        const wrapper = mountPage();

        wrapper.findComponent({ name: 'ResourceSelector' }).vm.$emit('select', SPACE_ID);

        expect(trackFilter).not.toHaveBeenCalled();
    });

    it('sends nothing when the page is drawn', () => {
        mountPage();

        expect(trackFilter).not.toHaveBeenCalled();
    });
});

describe('the view filter', () => {
    it('reports the view the calendar says was switched to', () => {
        const wrapper = mountPage();

        wrapper.findComponent({ name: 'BookingCalendar' }).vm.$emit('viewChange', 'week');

        expect(trackFilter).toHaveBeenCalledExactlyOnceWith('view', 'week');
    });
});

describe('BookingCalendar views', () => {
    function mountCalendar(): { wrapper: ReturnType<typeof mount>; draw: (type: string) => void } {
        const wrapper = mount(BookingCalendar, {
            props: { resourceId: 'resource-1', minDate: '2026-11-09' },
        });
        const options = wrapper.findComponent(FullCalendar).props('options') as CalendarOptions;

        return {
            wrapper,
            draw: (type: string): void => {
                (options.datesSet as (info: unknown) => void)({ view: { type } });
            },
        };
    }

    it('does not tell about the first view drawn', () => {
        const { wrapper, draw } = mountCalendar();

        draw('dayGridMonth');

        expect(wrapper.emitted('viewChange')).toBeUndefined();
    });

    it('does not tell about ‹ › or "Hoy", which keep the view', () => {
        const { wrapper, draw } = mountCalendar();

        draw('dayGridMonth');
        draw('dayGridMonth');
        draw('dayGridMonth');

        expect(wrapper.emitted('viewChange')).toBeUndefined();
    });

    it('does not tell about the month a rebuilt calendar starts on after the space changes', async () => {
        const { wrapper, draw } = mountCalendar();

        draw('dayGridMonth');
        draw('timeGridWeek');
        expect(wrapper.emitted('viewChange')).toEqual([['week']]);

        await wrapper.setProps({ resourceId: 'resource-2' });
        draw('dayGridMonth');

        expect(wrapper.emitted('viewChange')).toEqual([['week']]);
    });

    it('tells each switch to another view with its name', () => {
        const { wrapper, draw } = mountCalendar();

        draw('dayGridMonth');
        draw('timeGridWeek');
        draw('timeGridWeek');
        draw('timeGridDay');
        draw('dayGridMonth');

        expect(wrapper.emitted('viewChange')).toEqual([['week'], ['day'], ['month']]);
    });
});
