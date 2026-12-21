/**
 * Szolgáltatásmenü-fa: sorrend, áthelyezés és a szerkesztő ellenőrzése (kategória › almenü ›
 * szolgáltatás). A végleges ellenőrzést a szerver végzi; ez ugyanazokat a magyar üzeneteket adja.
 */
import type {
    ApprovalMode,
    ServiceNode,
    ServiceVisibility,
} from '@/types/foglalo';

export type NodeRef = { kind: ServiceNode['kind']; id: number };

export type ServiceDraft = {
    kind: 'service';
    id: number | null;
    name: string;
    parentId: number | null;
    /** Szövegként, ahogy a mezőben áll. */
    durationMin: string;
    visibility: ServiceVisibility;
    approvalMode: ApprovalMode;
    staffIds: number[];
};

export type CategoryDraft = {
    kind: 'category';
    id: number | null;
    name: string;
    parentId: number | null;
};

export type MenuDraft = ServiceDraft | CategoryDraft;

export type DraftErrors = Partial<
    Record<'name' | 'parentId' | 'durationMin' | 'staffIds', string>
>;

export const CIRCULAR_PARENT_ERROR =
    'A kategória nem lehet saját maga vagy saját almenüjének a szülője. Válasszon másikat!';

export const isRef = (node: ServiceNode, ref: NodeRef) =>
    node.kind === ref.kind && node.id === ref.id;

/** A `ref` testvérlistáját az `edit` adja vissza; a fa többi része változatlan. */
function editSiblings(
    nodes: ServiceNode[],
    ref: NodeRef,
    edit: (siblings: ServiceNode[], index: number) => ServiceNode[],
): ServiceNode[] {
    const index = nodes.findIndex((node) => isRef(node, ref));

    if (index !== -1) {
        return edit(nodes, index);
    }

    return nodes.map((node) =>
        node.kind === 'category'
            ? { ...node, children: editSiblings(node.children, ref, edit) }
            : node,
    );
}

export function findNode(
    nodes: ServiceNode[],
    ref: NodeRef,
): ServiceNode | null {
    for (const node of nodes) {
        if (isRef(node, ref)) {
            return node;
        }

        if (node.kind === 'category') {
            const found = findNode(node.children, ref);

            if (found) {
                return found;
            }
        }
    }

    return null;
}

/** A szülő kategória azonosítója; főkategóriánál null, ismeretlen elemnél undefined. */
export function parentIdOf(
    nodes: ServiceNode[],
    ref: NodeRef,
    parentId: number | null = null,
): number | null | undefined {
    for (const node of nodes) {
        if (isRef(node, ref)) {
            return parentId;
        }

        if (node.kind === 'category') {
            const found = parentIdOf(node.children, ref, node.id);

            if (found !== undefined) {
                return found;
            }
        }
    }

    return undefined;
}

/** Egy hellyel feljebb (-1) vagy lejjebb (+1) a testvérei között; a szélén nem mozdul. */
export function moveNode(
    nodes: ServiceNode[],
    ref: NodeRef,
    delta: -1 | 1,
): ServiceNode[] {
    return editSiblings(nodes, ref, (siblings, index) => {
        const target = index + delta;

        if (target < 0 || target >= siblings.length) {
            return siblings;
        }

        const next = [...siblings];
        [next[index], next[target]] = [next[target], next[index]];

        return next;
    });
}

export function replaceNode(
    nodes: ServiceNode[],
    ref: NodeRef,
    replacement: ServiceNode,
): ServiceNode[] {
    return editSiblings(nodes, ref, (siblings, index) =>
        siblings.map((node, position) =>
            position === index ? replacement : node,
        ),
    );
}

export function removeNode(nodes: ServiceNode[], ref: NodeRef): ServiceNode[] {
    return editSiblings(nodes, ref, (siblings, index) =>
        siblings.filter((_, position) => position !== index),
    );
}

/** A szülő végére (null: főkategóriaként a fa végére). */
export function appendNode(
    nodes: ServiceNode[],
    parentId: number | null,
    node: ServiceNode,
): ServiceNode[] {
    if (parentId === null) {
        return [...nodes, node];
    }

    return nodes.map((current) =>
        current.kind !== 'category'
            ? current
            : current.id === parentId
              ? { ...current, children: [...current.children, node] }
              : {
                    ...current,
                    children: appendNode(current.children, parentId, node),
                },
    );
}

/** Minden kategória útvonalas felirattal, pl. „Vizsgálatok › Szakvizsgálatok”. */
export function categoryOptions(
    nodes: ServiceNode[],
    path: string[] = [],
): { id: number; label: string }[] {
    return nodes.flatMap((node) =>
        node.kind === 'category'
            ? [
                  { id: node.id, label: [...path, node.name].join(' › ') },
                  ...categoryOptions(node.children, [...path, node.name]),
              ]
            : [],
    );
}

/** Igaz, ha a `categoryId` maga a kategória vagy valamelyik leszármazottja. */
function isSelfOrDescendant(node: ServiceNode, categoryId: number): boolean {
    return (
        node.kind === 'category' &&
        (node.id === categoryId ||
            node.children.some((child) =>
                isSelfOrDescendant(child, categoryId),
            ))
    );
}

export function validateDraft(
    draft: MenuDraft,
    tree: ServiceNode[],
): DraftErrors {
    const errors: DraftErrors = {};

    if (draft.name.trim() === '') {
        errors.name = 'Adjon meg nevet!';
    }

    if (draft.kind === 'service') {
        if (draft.parentId === null) {
            errors.parentId = 'Válassza ki, melyik kategóriába tartozik!';
        }

        if (
            !/^\d+$/.test(draft.durationMin.trim()) ||
            Number(draft.durationMin) < 1
        ) {
            errors.durationMin = 'A hossz legalább 1 perc, egész számmal.';
        }
    } else if (draft.id !== null && draft.parentId !== null) {
        const self = findNode(tree, { kind: 'category', id: draft.id });

        if (self && isSelfOrDescendant(self, draft.parentId)) {
            errors.parentId = CIRCULAR_PARENT_ERROR;
        }
    }

    return errors;
}
