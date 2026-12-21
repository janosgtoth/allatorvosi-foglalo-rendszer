import { formatDay, formatTime } from '@/lib/format';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { DataTable } from '@/components/foglalo/data-table';
import { Section } from '@/components/foglalo/section';
import type { AuditEvent } from '@/types/foglalo';

export type AuditLogProps = {
    events: AuditEvent[];
};

export default function AuditLog({ events }: AuditLogProps) {
    return (
        <AdminPage screen="audit" title="Napló">
            <Section
                id="naplo"
                title="Műveletek"
                description="A napló a műveletet, a kezdeményezőt és az időt rögzíti. Érzékeny szöveg (gazdinév, e-mail-cím, állatnév, panasz) nem kerül bele."
            >
                <DataTable
                    caption="Napló"
                    rows={events}
                    rowKey={(event) => event.id}
                    initialSort={{ key: 'time', direction: 'desc' }}
                    empty="Még nincs naplózott művelet."
                    columns={[
                        {
                            key: 'time',
                            header: 'Idő',
                            sortValue: (event) => event.occurredAt,
                            className: 'w-64 whitespace-nowrap',
                            cell: (event) => (
                                <>
                                    {formatDay(event.occurredAt)}{' '}
                                    <span className="font-mono font-medium">
                                        {formatTime(event.occurredAt)}
                                    </span>
                                </>
                            ),
                        },
                        {
                            key: 'actor',
                            header: 'Kezdeményező',
                            sortValue: (event) => event.actor,
                            cell: (event) => event.actor,
                        },
                        {
                            key: 'action',
                            header: 'Művelet',
                            sortValue: (event) => event.action,
                            cell: (event) => (
                                <span className="font-semibold">
                                    {event.action}
                                </span>
                            ),
                        },
                        {
                            key: 'subject',
                            header: 'Tárgy',
                            cell: (event) => event.subject,
                        },
                    ]}
                />
            </Section>
        </AdminPage>
    );
}
