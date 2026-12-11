import { Head } from '@inertiajs/react';
import { record } from '@/routes/expenses';

export default function Record() {
    return (
        <>
            <Head title="Anotar" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <h1 className="text-lg font-semibold">Anotar</h1>
            </div>
        </>
    );
}

Record.layout = {
    breadcrumbs: [
        {
            title: 'Anotar',
            href: record(),
        },
    ],
};