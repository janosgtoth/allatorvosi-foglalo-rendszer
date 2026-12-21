import { Phone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** A rendelő telefonszáma hívható gombként (48 px), pl. módosításhoz vagy érvénytelen linknél. */
export function PhoneLink({
    phone,
    className,
}: {
    phone: string;
    className?: string;
}) {
    return (
        <Button asChild variant="outline" className={cn('w-fit', className)}>
            <a href={`tel:${phone.replace(/\s+/g, '')}`}>
                <Phone aria-hidden="true" strokeWidth={2.25} />
                {phone}
            </a>
        </Button>
    );
}
