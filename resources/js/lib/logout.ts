import { router } from '@inertiajs/react';
import { clear as clearOfflineQueue } from '@/lib/offline-queue';
import { logout } from '@/routes';

export async function logoutAndClearQueue(): Promise<void> {
    await clearOfflineQueue();
    router.flushAll();
    router.post(logout.url());
}
