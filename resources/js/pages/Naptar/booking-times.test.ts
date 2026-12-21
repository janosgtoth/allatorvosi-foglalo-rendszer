import { describe, expect, it } from 'vite-plus/test';
import { minuteSteps, timeBounds, timeError } from './booking-times';

describe('kézi foglalás: kezdés és vég', () => {
    it('a mai napon a jelen perce utáni első 5 perctől enged, más napon a sáv elejétől', () => {
        expect(timeBounds(600, 720, 613)).toEqual({ min: 615, max: 720 });
        expect(timeBounds(600, 720, 615)).toEqual({ min: 620, max: 720 });
        expect(timeBounds(600, 720, 590)).toEqual({ min: 600, max: 720 });
        expect(timeBounds(600, 720, null)).toEqual({ min: 600, max: 720 });
    });

    it('a nem kerek szabad sort az 5 perces rácsra szűkíti', () => {
        expect(timeBounds(588, 623, null)).toEqual({ min: 590, max: 620 });
    });

    it('a választható időpontok 5 percenként, mindkét véggel', () => {
        expect(minuteSteps(600, 615)).toEqual([600, 605, 610, 615]);
        expect(minuteSteps(600, 600)).toEqual([600]);
        expect(minuteSteps(605, 600)).toEqual([]);
    });

    it('a vizitnek a szabad keretbe kell férnie, a vége a kezdés után', () => {
        const bounds = { min: 600, max: 720 };

        expect(timeError(600, 660, bounds)).toBeNull();
        expect(timeError(660, 660, bounds)).toBe(
            'A vége a kezdés után legyen.',
        );
        expect(timeError(690, 730, bounds)).toBe(
            'A vizit csak 10:00 és 12:00 között lehet.',
        );
    });
});
