import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { exportMethod } from '@/routes/expenses';

const className =
    'h-11 rounded-lg border-0 bg-transparent px-2 text-base font-medium text-inherit shadow-none hover:bg-white/10 hover:text-inherit lg:hidden';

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
                <span className="max-w-28 text-left text-xs leading-snug whitespace-normal">
                    CSV · Requiere conexión
                </span>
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
