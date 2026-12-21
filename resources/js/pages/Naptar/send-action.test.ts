import { expect, test, vi } from 'vite-plus/test';
import type { StaffAction } from '@/types/foglalo';
import { sendStaffAction } from './send-action';

const { post, error } = vi.hoisted(() => ({ post: vi.fn(), error: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post } }));
vi.mock('sonner', () => ({ toast: { error } }));

const publicId = '0b9e7c1a-1111-4222-8333-444455556666';

test.each([
    ['approve', 'elfogadas'],
    ['reject', 'elutasitas'],
    ['cancel', 'lemondas'],
    ['arrive', 'erkeztetes'],
    ['no_show', 'nem-jelent-meg'],
] as const)('%s → /vizitek/{public_id}/%s', (type, slug) => {
    post.mockClear();

    void sendStaffAction({ type, appointmentId: 5, publicId });

    expect(post).toHaveBeenCalledWith(
        `/vizitek/${publicId}/${slug}`,
        {},
        expect.objectContaining({ preserveScroll: true }),
    );
});

test('a jegyművelet a jegyvégpontra megy', () => {
    post.mockClear();

    void sendStaffAction({ type: 'start', ticketId: 7 });

    expect(post).toHaveBeenCalledWith(
        '/jegyek/7/ellatas-kezdete',
        {},
        expect.anything(),
    );
});

test('az átfoglalás a perform végpontra küldi az új kezdést és a munkatársat', () => {
    post.mockClear();

    void sendStaffAction({
        type: 'reschedule',
        appointmentId: 5,
        publicId,
        startsAt: '2027-01-13T15:00:00+01:00',
        staffId: 1,
    });

    expect(post).toHaveBeenCalledWith(
        `/vizitek/${publicId}/atfoglalas`,
        { startsAt: '2027-01-13T15:00:00+01:00', staffId: 1 },
        expect.objectContaining({ preserveScroll: true }),
    );
});

test('a kézi foglalás a /nap/foglalasok végpontra megy; hibánál toast és hamis, sikernél igaz', async () => {
    post.mockClear();
    error.mockClear();

    const booking: Extract<StaffAction, { type: 'book' }>['booking'] = {
        serviceId: 1,
        staffId: 3,
        startsAt: '2027-01-13T15:00:00+01:00',
        requestKey: '7d0e1c2b-5555-4666-8777-888899990000',
        details: {
            ownerName: 'Teszt Tamás',
            petName: 'Folti',
            returning: true,
            species: null,
            email: '',
            note: null,
        },
    };

    const failed = sendStaffAction({ type: 'book', booking });
    expect(post).toHaveBeenLastCalledWith(
        '/nap/foglalasok',
        booking,
        expect.objectContaining({ preserveState: true }),
    );
    const failedOptions = post.mock.lastCall![2];
    failedOptions.onError({ booking: 'Ez az időpont már nem foglalható.' });
    failedOptions.onFinish();
    await expect(failed).resolves.toBe(false);
    expect(error).toHaveBeenCalledWith('Ez az időpont már nem foglalható.');

    const booked = sendStaffAction({ type: 'book', booking });
    const bookedOptions = post.mock.lastCall![2];
    bookedOptions.onSuccess();
    bookedOptions.onFinish();
    await expect(booked).resolves.toBe(true);
});
