import { router, usePage } from '@inertiajs/react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { setYear } from '@/routes/session';

export function YearToggle() {
    const { active_year } = usePage<{ active_year?: number }>().props;

    const years = Array.from({ length: 5 }, (_, i) => new Date().getFullYear() - i);
    const fallback = years[0];

    return (
        <Select
            value={active_year != null ? String(active_year) : String(fallback)}
            onValueChange={(value) => router.post(setYear.url(), { year: Number(value) })}
        >
            <SelectTrigger className="h-8 w-24 text-xs">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {years.map((y) => (
                    <SelectItem key={y} value={String(y)}>
                        {y}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
