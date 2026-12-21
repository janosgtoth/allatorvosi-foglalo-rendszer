import { usePage } from '@inertiajs/react';
import { DEMO_DATE } from '@/demo/clinic';
import Arrival from './Arrival';
import Choose from './Choose';
import ChooseSlot from './ChooseSlot';
import Details from './Details';
import Earliest from './Earliest';
import Home from './Home';
import Result from './Result';
import { SummaryView } from './Summary';
import Summary from './Summary';
import * as demo from './demo';

/** A routes/preview/gazdi.php `screen` propjai. */
export type GazdiPreviewScreen =
    | 'home'
    | 'by-service'
    | 'by-service-staff'
    | 'by-staff'
    | 'by-staff-services'
    | 'earliest'
    | 'earliest-result'
    | 'earliest-tie'
    | 'slots'
    | 'slots-short'
    | 'slots-empty'
    | 'details'
    | 'details-new'
    | 'details-errors'
    | 'summary'
    | 'summary-auto'
    | 'summary-sending'
    | 'conflict'
    | 'conflict-changed'
    | 'result-pending'
    | 'result-confirmed'
    | 'arrival'
    | 'arrival-early'
    | 'arrival-done'
    | 'arrival-already'
    | 'arrival-expired'
    | 'arrival-invalid';

/**
 * Előnézeti csomagoló: a valódi gazdi oldalakat rendereli a ./demo.ts propsaival.
 * A lekérdezési paraméterek (kategoria, szolgaltatas, munkatars, nap, kezdes) a
 * végigkattintható demóutat viszik tovább.
 */
export default function GazdiPreview({
    screen,
}: {
    screen: GazdiPreviewScreen;
}) {
    const { url } = usePage();
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    const number = (key: string, fallback: number) =>
        Number(query.get(key) ?? fallback);

    switch (screen) {
        case 'home':
            return <Home {...demo.home()} />;
        case 'by-service':
            return (
                <Choose
                    {...demo.byService(
                        query.has('kategoria') ? number('kategoria', 0) : null,
                    )}
                />
            );
        case 'by-service-staff':
            return (
                <Choose {...demo.byServiceStaff(number('szolgaltatas', 11))} />
            );
        case 'by-staff':
            return <Choose {...demo.byStaff()} />;
        case 'by-staff-services':
            return <Choose {...demo.byStaffServices(number('munkatars', 2))} />;
        case 'earliest':
            return <Choose {...demo.earliestServices()} />;
        case 'earliest-result':
            return <Earliest {...demo.earliest(number('szolgaltatas', 21))} />;
        case 'earliest-tie':
            return <Earliest {...demo.earliest(11)} />;
        case 'slots':
            return (
                <ChooseSlot
                    {...demo.slots(
                        number('szolgaltatas', 31),
                        query.get('munkatars') ?? '1',
                        query.get('nap') ?? DEMO_DATE,
                    )}
                />
            );
        case 'slots-short':
            return <ChooseSlot {...demo.slots(11, 'barki', DEMO_DATE)} />;
        case 'slots-empty':
            return <ChooseSlot {...demo.slots(31, '1', '2027-01-16')} />;
        case 'conflict':
            return <ChooseSlot {...demo.conflict()} />;
        case 'conflict-changed':
            return (
                <ChooseSlot
                    {...demo.conflict(
                        'A vizit adatai közben megváltoztak. Kérjük, válasszon újra időpontot!',
                    )}
                />
            );
        case 'details':
            return <Details {...demo.details(query, 'blank')} />;
        case 'details-new':
            return <Details {...demo.details(query, 'new')} />;
        case 'details-errors':
            return <Details {...demo.details(query, 'errors')} />;
        case 'summary':
            return <Summary {...demo.summary(query, 21)} />;
        case 'summary-auto':
            return <Summary {...demo.summary(query, 31)} />;
        case 'summary-sending': {
            const {
                submitUrl: _url,
                submissionKey: _key,
                ...props
            } = demo.summary(query, 21);

            return <SummaryView {...props} sending onSubmit={() => {}} />;
        }
        case 'result-pending':
            return <Result {...demo.result('pending')} />;
        case 'result-confirmed':
            return <Result {...demo.result('confirmed')} />;
        case 'arrival':
            return <Arrival {...demo.arrival('ready')} />;
        case 'arrival-early':
            return <Arrival {...demo.arrival('too_early')} />;
        case 'arrival-done':
            return <Arrival {...demo.arrival('arrived', true)} />;
        case 'arrival-already':
            return <Arrival {...demo.arrival('arrived')} />;
        case 'arrival-expired':
            return <Arrival {...demo.arrival('expired')} />;
        case 'arrival-invalid':
            return <Arrival {...demo.arrival('invalid')} />;
    }
}
