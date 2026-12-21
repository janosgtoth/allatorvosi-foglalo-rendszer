/**
 * A gazdi oldalak prop-típusai. A szerver számolja ki a választható elemeket és a
 * hivatkozásokat (a kliens nem dönt láthatóságról, jogosultságról vagy vizithosszról);
 * az előnézet ugyanezt a formát a ./demo.ts-ből kapja.
 */
import type {
    ApprovalMode,
    IsoDate,
    IsoDateTime,
    SlotOption,
    Species,
} from '@/types/foglalo';

/** A foglalás négy lépése a lépésjelzőben. */
export type BookingStep = 'visit' | 'slot' | 'details' | 'summary';

/**
 * Egy eddigi választás a lap tetején, pl. { label: 'Vizit', value: 'Kontroll · 30 perc' };
 * a kiválasztott időpont nyers időkkel jön, a kliens formázza.
 */
export type SelectionLine =
    | { label: string; value: string }
    | { label: string; startsAt: IsoDateTime; endsAt: IsoDateTime };

export type ChoiceOption =
    | {
          kind: 'category';
          id: number;
          name: string;
          /** A benne foglalható nyilvános vizitek neve (tájékoztatás). */
          serviceNames: string[];
          href: string;
      }
    | {
          kind: 'service';
          id: number;
          name: string;
          durationMin: number;
          approvalMode: ApprovalMode;
          href: string;
          /** A „Legkorábbi időpont” úton: az első szabad nyilvános kezdés; null, ha a horizonton nincs. */
          earliestAt?: IsoDateTime | null;
      }
    | {
          kind: 'staff';
          id: number;
          name: string;
          serviceNames: string[];
          href: string;
      }
    | { kind: 'anyone'; href: string };

export type ChoiceGroup = { heading: string | null; options: ChoiceOption[] };

/** Egy szabad kezdés a hivatkozással, amely a következő lépésre visz. */
export type LinkedSlot = SlotOption & { href: string };

/** Az adatlap űrlapja: a „Járt már nálunk?” kérdés kezdetben megválaszolatlan. */
export type DetailsForm = {
    ownerName: string;
    petName: string;
    returning: boolean | null;
    species: Species | null;
    email: string;
    note: string;
};

export type DetailsField = keyof DetailsForm;

export type FieldErrors = Partial<Record<DetailsField, string>>;

/** A kiválasztott vizit az összesítőn. */
export type VisitChoice = {
    serviceName: string;
    durationMin: number;
    approvalMode: ApprovalMode;
    staffName: string;
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
};

export type NextAvailable = { date: IsoDate; href: string } | null;
