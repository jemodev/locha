import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { exportMethod } from '@/routes/expenses';

const className =
    'h-11 rounded-xl bg-card px-3.5 text-sm font-semibold shadow-none';

export default function ExportCsvButton({ month }: { month: string }) {
    const online = useOnlineStatus();

    if (!online) {
        return (
            <Button
                type="button"
                variant="outline"
                disabled
                data-test="export-csv"
                className={className}
            >
                <Download />
                CSV · Requiere conexión
            </Button>
        );
    }

    return (
        <Button
            asChild
            variant="outline"
            data-test="export-csv"
            className={className}
        >
            <a href={exportMethod.url({ query: { month } })} download>
                <Download />
                CSV
            </a>
        </Button>
    );
}
