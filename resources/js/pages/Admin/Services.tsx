import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Pill } from '@/components/foglalo/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { APPROVAL_MODE_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { ConflictList } from '@/pages/Admin/components/conflict-list';
import {
    ChoiceGroup,
    describedBy,
    Field,
    FieldError,
} from '@/components/foglalo/field';
import { Section } from '@/components/foglalo/section';
import {
    appendNode,
    categoryOptions,
    findNode,
    isRef,
    moveNode,
    parentIdOf,
    removeNode,
    replaceNode,
    validateDraft,
} from '@/pages/Admin/service-tree';
import type {
    DraftErrors,
    MenuDraft,
    NodeRef,
} from '@/pages/Admin/service-tree';
import {
    store as storeCategory,
    update as updateCategory,
} from '@/routes/admin/categories';
import {
    reorder as reorderMenu,
    store as storeService,
    update as updateService,
} from '@/routes/admin/services';
import type {
    ScheduleConflict,
    ServiceCategory,
    ServiceNode,
    StaffMember,
} from '@/types/foglalo';

export type ServicesProps = {
    tree: ServiceCategory[];
    staff: StaffMember[];
    /** A szerkesztő kezdőállapota, pl. a szerver által hibával visszaküldött beküldés. */
    initialDraft?: MenuDraft | null;
    errors?: DraftErrors;
    /** A munkatárs kivételét megakasztó vizitek (a szerver elutasított mentése után). */
    conflicts?: ScheduleConflict[];
    /** Előnézet: a műveletek helyben futnak, valódi végpont nélkül. */
    local?: boolean;
};

/** A szerver mezőkulcsai a szerkesztő mezőire (a szolgáltatás kategóriája is a `parentId`). */
function draftErrorsOf(server: Record<string, string>): DraftErrors {
    return {
        name: server.name,
        parentId: server.parent_id ?? server.category_id,
        durationMin: server.duration_min,
        staffIds:
            server.staff_ids ??
            Object.entries(server).find(([key]) =>
                key.startsWith('staff_ids.'),
            )?.[1],
    };
}

function draftOf(node: ServiceNode, tree: ServiceNode[]): MenuDraft {
    const parentId = parentIdOf(tree, node) ?? null;

    return node.kind === 'service'
        ? {
              kind: 'service',
              id: node.id,
              name: node.name,
              parentId,
              durationMin: String(node.durationMin),
              visibility: node.visibility,
              approvalMode: node.approvalMode,
              staffIds: node.staffIds,
          }
        : { kind: 'category', id: node.id, name: node.name, parentId };
}

/** Mentés a szerveren (`admin.services.*`, `admin.categories.*`); az előnézet (`local`) helyben utánozza. */
export default function Services({
    tree: initialTree,
    staff,
    initialDraft = null,
    errors: initialErrors = {},
    conflicts = [],
    local = false,
}: ServicesProps) {
    const [localTree, setTree] = useState<ServiceNode[]>(initialTree);
    // A szerveres mentés után a frissülő propsok hozzák a fát.
    const tree = local ? localTree : initialTree;
    const [draft, setDraft] = useState<MenuDraft | null>(initialDraft);
    const [errors, setErrors] = useState<DraftErrors>(initialErrors);
    // Kérés közben a Mentés tiltva: a dupla kattintás ne hozzon létre két egyforma elemet.
    const [saving, setSaving] = useState(false);
    const selected: NodeRef | null =
        draft && draft.id !== null ? { kind: draft.kind, id: draft.id } : null;
    const current = selected ? findNode(tree, selected) : null;
    const options = categoryOptions(tree);

    function startEditing(next: MenuDraft) {
        setDraft(next);
        setErrors({});
    }

    function save() {
        if (!draft || saving) {
            return;
        }

        const found = validateDraft(draft, tree);
        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        if (!local) {
            const options = {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setDraft(null),
                onError: (server: Record<string, string>) =>
                    setErrors(draftErrorsOf(server)),
            };
            const name = draft.name.trim();

            if (draft.kind === 'category') {
                const payload = { name, parent_id: draft.parentId };

                if (draft.id === null) {
                    router.post(storeCategory.url(), payload, options);
                } else {
                    router.patch(
                        updateCategory.url(draft.id),
                        payload,
                        options,
                    );
                }
            } else {
                const payload = {
                    name,
                    category_id: draft.parentId,
                    duration_min: Number(draft.durationMin),
                    visibility: draft.visibility,
                    approval_mode: draft.approvalMode,
                    staff_ids: draft.staffIds,
                };

                if (draft.id === null) {
                    router.post(storeService.url(), payload, options);
                } else {
                    router.patch(updateService.url(draft.id), payload, options);
                }
            }

            return;
        }

        const id = draft.id ?? Date.now();
        const ref: NodeRef = { kind: draft.kind, id };
        const existing = draft.id === null ? null : findNode(tree, ref);
        const node: ServiceNode =
            draft.kind === 'service'
                ? {
                      kind: 'service',
                      id,
                      name: draft.name.trim(),
                      durationMin: Number(draft.durationMin),
                      visibility: draft.visibility,
                      approvalMode: draft.approvalMode,
                      staffIds: draft.staffIds,
                      active: existing?.active ?? true,
                  }
                : {
                      kind: 'category',
                      id,
                      name: draft.name.trim(),
                      active: existing?.active ?? true,
                      children:
                          existing?.kind === 'category'
                              ? existing.children
                              : [],
                  };
        const next =
            existing && parentIdOf(tree, ref) === draft.parentId
                ? replaceNode(tree, ref, node)
                : appendNode(
                      existing ? removeNode(tree, ref) : tree,
                      draft.parentId,
                      node,
                  );

        setTree(next);
        setDraft(draftOf(node, next));
        toast.success(`Mentve: ${node.name}`);
    }

    function toggleArchived(node: ServiceNode) {
        if (!local) {
            const url =
                node.kind === 'category'
                    ? updateCategory.url(node.id)
                    : updateService.url(node.id);

            router.patch(
                url,
                { active: !node.active },
                { preserveScroll: true },
            );

            return;
        }

        setTree(replaceNode(tree, node, { ...node, active: !node.active }));
        toast.success(
            node.active
                ? `Archiválva: ${node.name}. A gazdi nem látja, a meglévő foglalások megmaradnak.`
                : `Visszaállítva: ${node.name}.`,
        );
    }

    return (
        <AdminPage screen="services" title="Szolgáltatásmenü">
            <div className="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_26rem]">
                <Section
                    id="menu"
                    title="Menü"
                    description="A gazdi ebben a sorrendben látja a nyilvános, aktív elemeket. Az archivált ág nem jelenik meg, és nem foglalható."
                    actions={
                        <>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    startEditing({
                                        kind: 'category',
                                        id: null,
                                        name: '',
                                        parentId: null,
                                    })
                                }
                            >
                                <Plus aria-hidden="true" />
                                Új kategória
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    startEditing({
                                        kind: 'service',
                                        id: null,
                                        name: '',
                                        parentId: options[0]?.id ?? null,
                                        durationMin: '20',
                                        visibility: 'public',
                                        approvalMode: 'manual',
                                        staffIds: [],
                                    })
                                }
                            >
                                <Plus aria-hidden="true" />
                                Új szolgáltatás
                            </Button>
                        </>
                    }
                >
                    <MenuTree
                        nodes={tree}
                        depth={0}
                        staff={staff}
                        selected={selected}
                        onEdit={(node) => startEditing(draftOf(node, tree))}
                        onMove={(node, delta) =>
                            local
                                ? setTree(moveNode(tree, node, delta))
                                : router.post(
                                      reorderMenu.url(),
                                      {
                                          kind: node.kind,
                                          id: node.id,
                                          direction: delta,
                                      },
                                      { preserveScroll: true },
                                  )
                        }
                    />
                </Section>

                <aside
                    aria-labelledby="szerkeszto-cim"
                    className="rounded-lg bg-paper p-5"
                >
                    {draft === null ? (
                        <>
                            <h2
                                id="szerkeszto-cim"
                                className="text-lg font-extrabold"
                            >
                                Szerkesztés
                            </h2>
                            <p className="mt-2 text-[15px] text-mute">
                                Válasszon elemet a menüből, vagy vegyen fel
                                újat.
                            </p>
                        </>
                    ) : (
                        <form
                            noValidate
                            onSubmit={(event) => {
                                event.preventDefault();
                                save();
                            }}
                            className="flex flex-col gap-5"
                        >
                            <h2
                                id="szerkeszto-cim"
                                className="text-lg font-extrabold"
                            >
                                {draft.kind === 'service'
                                    ? draft.id === null
                                        ? 'Új szolgáltatás'
                                        : 'Szolgáltatás szerkesztése'
                                    : draft.id === null
                                      ? 'Új kategória'
                                      : 'Kategória szerkesztése'}
                            </h2>

                            <Field id="nev" label="Név" error={errors.name}>
                                <Input
                                    id="nev"
                                    value={draft.name}
                                    onChange={(event) =>
                                        setDraft({
                                            ...draft,
                                            name: event.target.value,
                                        })
                                    }
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                    aria-describedby={describedBy(
                                        'nev',
                                        null,
                                        errors.name,
                                    )}
                                    className="bg-white"
                                />
                            </Field>

                            <Field
                                id="szulo"
                                label={
                                    draft.kind === 'service'
                                        ? 'Kategória vagy almenü'
                                        : 'Szülő kategória'
                                }
                                hint={
                                    draft.kind === 'category'
                                        ? 'Szülő nélkül főkategória lesz, szülővel almenü.'
                                        : undefined
                                }
                                error={errors.parentId}
                            >
                                <Select
                                    value={
                                        draft.parentId === null
                                            ? 'none'
                                            : String(draft.parentId)
                                    }
                                    onValueChange={(value) =>
                                        setDraft({
                                            ...draft,
                                            parentId:
                                                value === 'none'
                                                    ? null
                                                    : Number(value),
                                        })
                                    }
                                >
                                    <SelectTrigger
                                        id="szulo"
                                        aria-invalid={
                                            errors.parentId ? true : undefined
                                        }
                                        aria-describedby={describedBy(
                                            'szulo',
                                            draft.kind === 'category',
                                            errors.parentId,
                                        )}
                                        className="w-full bg-white text-[15px]"
                                    >
                                        <SelectValue placeholder="Válasszon…" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {draft.kind === 'category' && (
                                            <SelectItem value="none">
                                                Nincs (főkategória)
                                            </SelectItem>
                                        )}
                                        {options.map((option) => (
                                            <SelectItem
                                                key={option.id}
                                                value={String(option.id)}
                                            >
                                                {option.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>

                            {draft.kind === 'service' && (
                                <>
                                    <Field
                                        id="hossz"
                                        label="Hossz (perc)"
                                        hint="Pozitív egész szám. A 10 perces időpontrács ettől független."
                                        error={errors.durationMin}
                                    >
                                        <Input
                                            id="hossz"
                                            inputMode="numeric"
                                            value={draft.durationMin}
                                            onChange={(event) =>
                                                setDraft({
                                                    ...draft,
                                                    durationMin:
                                                        event.target.value,
                                                })
                                            }
                                            aria-invalid={
                                                errors.durationMin
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy(
                                                'hossz',
                                                true,
                                                errors.durationMin,
                                            )}
                                            className="w-32 bg-white font-mono"
                                        />
                                    </Field>

                                    <ChoiceGroup
                                        name="lathatosag"
                                        legend="Láthatóság"
                                        value={draft.visibility}
                                        onChange={(visibility) =>
                                            setDraft({ ...draft, visibility })
                                        }
                                        choices={[
                                            {
                                                value: 'public',
                                                label: 'Nyilvános',
                                                hint: 'A gazdi is foglalhatja online.',
                                            },
                                            {
                                                value: 'internal',
                                                label: 'Csak belső',
                                                hint: 'Csak a személyzet foglalhatja, a gazdi nem látja.',
                                            },
                                        ]}
                                    />

                                    <ChoiceGroup
                                        name="jovahagyas"
                                        legend="Jóváhagyás"
                                        value={draft.approvalMode}
                                        onChange={(approvalMode) =>
                                            setDraft({ ...draft, approvalMode })
                                        }
                                        choices={[
                                            {
                                                value: 'manual',
                                                label: APPROVAL_MODE_LABELS.manual,
                                                hint: 'A gazdi gombja: „Kérelem elküldése”.',
                                            },
                                            {
                                                value: 'auto',
                                                label: APPROVAL_MODE_LABELS.auto,
                                                hint: 'A gazdi gombja: „Időpont foglalása”.',
                                            },
                                        ]}
                                    />

                                    {errors.staffIds &&
                                        conflicts.length > 0 && (
                                            <ConflictList
                                                conflicts={conflicts}
                                                staffName={(id) =>
                                                    staff.find(
                                                        (member) =>
                                                            member.id === id,
                                                    )?.displayName ??
                                                    'Munkatárs'
                                                }
                                                description="A kivett munkatárs naptárában jövőbeli vizit van ebből a szolgáltatásból. A szolgáltatás és a jogosultak listája változatlan maradt. Rendezés: előbb foglalja át vagy mondja le a vizitet, utána vegye ki a munkatársat."
                                            />
                                        )}
                                    <fieldset
                                        aria-describedby={describedBy(
                                            'jogosultak',
                                            null,
                                            errors.staffIds,
                                        )}
                                        className="flex flex-col gap-1.5"
                                    >
                                        <legend className="mb-1.5 text-[15px] font-semibold">
                                            Jogosult munkatársak
                                        </legend>
                                        {staff.map((member) => (
                                            <label
                                                key={member.id}
                                                className="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg px-1 hover:bg-ground"
                                            >
                                                <Checkbox
                                                    checked={draft.staffIds.includes(
                                                        member.id,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        setDraft({
                                                            ...draft,
                                                            staffIds:
                                                                checked === true
                                                                    ? [
                                                                          ...draft.staffIds,
                                                                          member.id,
                                                                      ]
                                                                    : draft.staffIds.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              member.id,
                                                                      ),
                                                        })
                                                    }
                                                    className="size-5 bg-white"
                                                />
                                                <span className="text-[15px]">
                                                    {member.displayName}
                                                </span>
                                            </label>
                                        ))}
                                        <p className="text-sm text-mute">
                                            {draft.staffIds.length === 0
                                                ? 'Senkit nem jelölt meg: a szolgáltatás senkinél nem foglalható.'
                                                : 'Csak a megjelöltek naptárába foglalható.'}
                                        </p>
                                        <FieldError
                                            id="jogosultak"
                                            error={errors.staffIds}
                                        />
                                    </fieldset>

                                    <p className="text-sm text-mute">
                                        A már rögzített foglalások megtartják az
                                        akkori nevet és hosszt.
                                    </p>
                                </>
                            )}

                            <div className="flex flex-wrap gap-3 border-t border-line pt-5">
                                <Button type="submit" disabled={saving}>
                                    Mentés
                                </Button>
                                {current && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => toggleArchived(current)}
                                    >
                                        {current.active
                                            ? 'Archiválás'
                                            : 'Visszaállítás'}
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => {
                                        setDraft(null);
                                        setErrors({});
                                    }}
                                >
                                    Mégse
                                </Button>
                            </div>
                        </form>
                    )}
                </aside>
            </div>
        </AdminPage>
    );
}

function MenuTree({
    nodes,
    depth,
    staff,
    selected,
    onEdit,
    onMove,
}: {
    nodes: ServiceNode[];
    depth: number;
    staff: StaffMember[];
    selected: NodeRef | null;
    onEdit: (node: ServiceNode) => void;
    onMove: (node: ServiceNode, delta: -1 | 1) => void;
}) {
    return (
        <ul className={cn(depth > 0 && 'ml-5 border-l border-line pl-4')}>
            {nodes.map((node, index) => {
                const isSelected = selected !== null && isRef(node, selected);

                return (
                    <li key={`${node.kind}-${node.id}`}>
                        <div className="flex items-center gap-1 border-b border-line py-1.5">
                            <button
                                type="button"
                                onClick={() => onEdit(node)}
                                aria-current={isSelected ? 'true' : undefined}
                                className={cn(
                                    'flex min-h-12 min-w-0 flex-1 flex-col items-start justify-center gap-0.5 rounded-md px-3 py-1.5 text-left hover:bg-ground',
                                    isSelected &&
                                        'bg-paper shadow-[inset_0_0_0_2px_var(--color-ink)]',
                                    !node.active && 'text-mute',
                                )}
                            >
                                <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span
                                        className={cn(
                                            node.kind === 'service'
                                                ? 'font-semibold'
                                                : depth === 0
                                                  ? 'text-[17px] font-extrabold'
                                                  : 'font-bold',
                                        )}
                                    >
                                        {node.name}
                                    </span>
                                    {node.kind === 'service' &&
                                        node.visibility === 'internal' && (
                                            <Pill tone="neutral">
                                                Csak belső
                                            </Pill>
                                        )}
                                    {!node.active && (
                                        <Pill tone="muted">Archivált</Pill>
                                    )}
                                </span>
                                <span className="text-sm text-mute">
                                    {node.kind === 'category' ? (
                                        `${depth === 0 ? 'Kategória' : 'Almenü'} · ${node.children.length} elem`
                                    ) : (
                                        <>
                                            <span className="font-mono font-medium text-ink">
                                                {node.durationMin}
                                            </span>{' '}
                                            perc ·{' '}
                                            {
                                                APPROVAL_MODE_LABELS[
                                                    node.approvalMode
                                                ]
                                            }{' '}
                                            ·{' '}
                                            {node.staffIds.length === 0
                                                ? 'senkinél nem foglalható'
                                                : staff
                                                      .filter((member) =>
                                                          node.staffIds.includes(
                                                              member.id,
                                                          ),
                                                      )
                                                      .map(
                                                          (member) =>
                                                              member.displayName,
                                                      )
                                                      .join(', ')}
                                        </>
                                    )}
                                </span>
                            </button>
                            <Button
                                variant="ghost"
                                size="icon"
                                disabled={index === 0}
                                onClick={() => onMove(node, -1)}
                                aria-label={`${node.name}: feljebb`}
                            >
                                <ArrowUp aria-hidden="true" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                disabled={index === nodes.length - 1}
                                onClick={() => onMove(node, 1)}
                                aria-label={`${node.name}: lejjebb`}
                            >
                                <ArrowDown aria-hidden="true" />
                            </Button>
                        </div>
                        {node.kind === 'category' &&
                            node.children.length > 0 && (
                                <MenuTree
                                    nodes={node.children}
                                    depth={depth + 1}
                                    staff={staff}
                                    selected={selected}
                                    onEdit={onEdit}
                                    onMove={onMove}
                                />
                            )}
                    </li>
                );
            })}
        </ul>
    );
}
