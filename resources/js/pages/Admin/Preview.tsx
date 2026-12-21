/**
 * Előnézeti csomagoló (/elonezet/admin/…): a valódi admin-oldalakat a @/demo kitalált
 * adataival rendereli. A képernyőt és a változatot a routes/preview/admin.php adja propsként.
 * Valódi végpontot nem hív: a műveletek helyben futnak.
 */
import { useState } from 'react';
import { toast } from 'sonner';
import {
    accounts,
    rooms,
    auditEvents,
    devices,
    kioskSettings,
    mailFailures,
    mailHealth,
    openingHours,
    pendingAlert,
    scheduleBlocks,
    scheduleConflicts,
    shiftRules,
    weekCapacity,
} from '@/demo/admin';
import {
    DEMO_DATE,
    demoAt,
    serviceBetegvizsgalat,
    serviceKismutet,
    serviceTree,
    staff,
} from '@/demo/clinic';
import {
    DEMO_STAFF_NOW,
    staffDayMinta,
    staffDayProba,
    staffDaysMintaLater,
} from '@/demo/naptar';
import { DEMO_PAIRING_CODE } from '@/demo/waiting-room';
import Accounts from '@/pages/Admin/Accounts';
import AuditLog from '@/pages/Admin/AuditLog';
import Devices from '@/pages/Admin/Devices';
import type { DeviceAction } from '@/pages/Admin/Devices';
import MailFailures from '@/pages/Admin/MailFailures';
import Overview from '@/pages/Admin/Overview';
import Schedule from '@/pages/Admin/Schedule';
import { CIRCULAR_PARENT_ERROR } from '@/pages/Admin/service-tree';
import Services from '@/pages/Admin/Services';
import { pendingDays } from '@/pages/Naptar/demo-actions';
import type { Device, DeviceProfile } from '@/types/foglalo';

export type AdminPreviewScreen =
    | 'overview'
    | 'services'
    | 'schedule'
    | 'devices'
    | 'mail'
    | 'accounts'
    | 'audit';

const WEEK_DATES = [11, 12, 13, 14, 15, 16, 17].map((day) => `2027-01-${day}`);

export default function AdminPreview({
    screen,
    variant,
}: {
    screen: AdminPreviewScreen;
    variant: string | null;
}) {
    switch (screen) {
        case 'overview':
            return (
                <Overview
                    view={variant === 'het' ? 'week' : 'day'}
                    date={DEMO_DATE}
                    now={DEMO_STAFF_NOW}
                    staff={staff}
                    days={[staffDayMinta, staffDayProba]}
                    week={{
                        isoWeek: 2,
                        dates: WEEK_DATES,
                        cells: weekCapacity,
                    }}
                    pendingDays={pendingDays([
                        staffDayMinta,
                        staffDayProba,
                        ...staffDaysMintaLater,
                    ])}
                    navigation={{
                        previous: '/elonezet/admin/osszesites',
                        next: '/elonezet/admin/osszesites',
                        today: '/elonezet/admin/osszesites',
                    }}
                    pendingAlert={pendingAlert}
                    initialStatus={variant === 'fuggo' ? 'pending' : 'all'}
                    local
                />
            );
        case 'services':
            // hiba: a Vizsgálatok kategóriát a saját almenüje (Szakvizsgálatok) alá tették.
            return variant === 'hiba' ? (
                <Services
                    tree={serviceTree}
                    staff={staff}
                    initialDraft={{
                        kind: 'category',
                        id: 2,
                        name: 'Vizsgálatok',
                        parentId: 5,
                    }}
                    errors={{ parentId: CIRCULAR_PARENT_ERROR }}
                    local
                />
            ) : (
                <Services
                    tree={serviceTree}
                    staff={staff}
                    initialDraft={
                        variant === 'szerkesztes'
                            ? {
                                  kind: 'service',
                                  id: serviceBetegvizsgalat.id,
                                  name: serviceBetegvizsgalat.name,
                                  parentId: 2,
                                  durationMin: String(
                                      serviceBetegvizsgalat.durationMin,
                                  ),
                                  visibility: serviceBetegvizsgalat.visibility,
                                  approvalMode:
                                      serviceBetegvizsgalat.approvalMode,
                                  staffIds: serviceBetegvizsgalat.staffIds,
                              }
                            : null
                    }
                    local
                />
            );
        case 'schedule':
            // utkozes: új szünet 18:00–18:30, amely a 18:00-s függő kérelmet takarja.
            return (
                <Schedule
                    today={DEMO_DATE}
                    isoWeek={2}
                    parityMode="iso"
                    parityAnchor={null}
                    currentParity="even"
                    staff={staff}
                    openingHours={openingHours}
                    shiftRules={shiftRules}
                    rooms={rooms}
                    blocks={scheduleBlocks}
                    draft={
                        variant === 'utkozes'
                            ? {
                                  id: 0,
                                  kind: 'break',
                                  staffId: 1,
                                  startsAt: demoAt('18:00'),
                                  endsAt: demoAt('18:30'),
                                  recurring: false,
                                  published: false,
                                  serviceLabel: null,
                                  targetKey: null,
                                  note: null,
                              }
                            : null
                    }
                    conflicts={variant === 'utkozes' ? scheduleConflicts : []}
                    internalTargets={[
                        { key: 'category:4', label: 'Beavatkozások' },
                        {
                            key: `service:${serviceKismutet.id}`,
                            label: serviceKismutet.name,
                        },
                    ]}
                    local
                />
            );
        case 'devices':
            return (
                <DevicesPreview
                    confirmRevokeId={variant === 'visszavonas' ? 1 : null}
                />
            );
        case 'mail':
            return (
                <MailFailures
                    now={DEMO_STAFF_NOW}
                    failures={variant === 'ures' ? [] : mailFailures}
                    health={
                        variant === 'ures'
                            ? { ...mailHealth, oldestPendingAt: null }
                            : mailHealth
                    }
                    local
                />
            );
        case 'accounts':
            return (
                <Accounts
                    accounts={accounts}
                    staff={staff}
                    rooms={rooms}
                    openCreate={variant === 'uj'}
                    local
                />
            );
        case 'audit':
            return <AuditLog events={auditEvents} />;
    }
}

/** Az új eszköz neve (a szerveren DeviceProfile::defaultName()). */
const DEVICE_NAMES: Record<DeviceProfile, string> = {
    kiosk: 'Bejárati tablet',
    display: 'Várótermi kijelző',
};
const PAIRING_MS = 10 * 60_000;

/**
 * Az eszközműveletek helyben. Az új kód mindig a demó párosítókódja, ezt a sorszámkiadó és a
 * kijelző előnézete is elfogadja. A lejárat a Devices órájához igazodik (DEMO_STAFF_NOW-tól jár).
 */
function DevicesPreview({
    confirmRevokeId,
}: {
    confirmRevokeId: number | null;
}) {
    const [list, setList] = useState(devices);
    const [issuing, setIssuing] = useState(kioskSettings);
    const [openedAt] = useState(() => Date.now());

    function apply(action: DeviceAction) {
        switch (action.type) {
            case 'pair': {
                const pairing = {
                    code: DEMO_PAIRING_CODE,
                    expiresAt: new Date(
                        Date.parse(DEMO_STAFF_NOW) +
                            (Date.now() - openedAt) +
                            PAIRING_MS,
                    ).toISOString(),
                };
                const waiting = list.find(
                    (device) =>
                        device.profile === action.profile &&
                        device.status === 'pairing',
                );
                const started: Device = {
                    id: Date.now(),
                    profile: action.profile,
                    name: DEVICE_NAMES[action.profile],
                    status: 'pairing',
                    pairedAt: null,
                    lastSeenAt: null,
                    pairing,
                };

                setList(
                    waiting
                        ? list.map((device) =>
                              device === waiting
                                  ? { ...device, pairing }
                                  : device,
                          )
                        : [...list, started],
                );

                return;
            }
            case 'cancel':
                setList(list.filter((device) => device.id !== action.deviceId));

                return;
            case 'revoke':
                setList(
                    list.map((device): Device =>
                        device.id === action.deviceId
                            ? { ...device, status: 'revoked', pairing: null }
                            : device,
                    ),
                );
                toast.success(
                    `Visszavonva: ${list.find((device) => device.id === action.deviceId)?.name ?? ''}.`,
                );

                return;
            case 'issuing':
                // A Devices a szünetet a propból olvassa, ezért az előnézet itt tartja.
                setIssuing({ ...issuing, issuingPaused: action.paused });
                toast.success(
                    action.paused
                        ? 'Mentve. A sorszámkiadó most nem ad ki kódot.'
                        : 'Mentve. A sorszámkiadó kódot ad ki.',
                );

                return;
            case 'message':
                setIssuing({ ...issuing, pausedMessage: action.message });
                toast.success('Mentve. A tájékoztató szöveg frissült.');
        }
    }

    return (
        <Devices
            now={DEMO_STAFF_NOW}
            devices={list}
            kioskSettings={issuing}
            confirmRevokeId={confirmRevokeId}
            stickerHref="/elonezet/admin/eszkozok/qr-matrica"
            onAction={apply}
        />
    );
}
