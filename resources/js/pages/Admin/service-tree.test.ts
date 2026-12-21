import { expect, test } from 'vite-plus/test';
import { serviceTree } from '@/demo/clinic';
import {
    CIRCULAR_PARENT_ERROR,
    moveNode,
    parentIdOf,
    validateDraft,
} from '@/pages/Admin/service-tree';

test('a kategória nem kerülhet saját maga vagy saját almenüje alá', () => {
    const category = (parentId: number | null) =>
        validateDraft(
            { kind: 'category', id: 2, name: 'Vizsgálatok', parentId },
            serviceTree,
        );

    expect(category(2).parentId).toBe(CIRCULAR_PARENT_ERROR);
    // 5 = Szakvizsgálatok, a Vizsgálatok almenüje.
    expect(category(5).parentId).toBe(CIRCULAR_PARENT_ERROR);
    expect(category(1)).toEqual({});
    expect(category(null)).toEqual({});
});

test('a szolgáltatás hossza pozitív egész perc', () => {
    const service = (durationMin: string) =>
        validateDraft(
            {
                kind: 'service',
                id: null,
                name: 'Fogkő-eltávolítás',
                parentId: 1,
                durationMin,
                visibility: 'public',
                approvalMode: 'manual',
                staffIds: [],
            },
            serviceTree,
        ).durationMin;

    expect(service('0')).toBeDefined();
    expect(service('-10')).toBeDefined();
    expect(service('12.5')).toBeDefined();
    expect(service('')).toBeDefined();
    expect(service('20')).toBeUndefined();
});

test('a sorrend csak a testvérek között változik, a szélén nem mozdul', () => {
    const karomvagas = { kind: 'service', id: 12 } as const;
    const moved = moveNode(serviceTree, karomvagas, -1);
    const first = moved[0];

    expect(
        first.kind === 'category' && first.children.map((c) => c.id),
    ).toEqual([12, 11]);
    expect(parentIdOf(moved, karomvagas)).toBe(1);
    expect(moveNode(serviceTree, { kind: 'category', id: 1 }, -1)).toEqual(
        serviceTree,
    );
});
