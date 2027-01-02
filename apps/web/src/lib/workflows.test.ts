import { describe, expect, it } from 'vitest';
import { conditionText } from './workflows';
describe('conditions on other modules’ events', () => {
  it('uses plain words, never the field name', () => {
    expect(conditionText({ field: 'event.days', op: 'gte', value: 3 }, 'leave.requested')).toBe(
      'how many days is at least 3',
    );
    expect(conditionText({ field: 'event.amount', op: 'gt', value: 50000 })).toBe(
      'the amount is more than R50 000',
    );
    expect(conditionText({ field: 'event.unknown_thing', op: 'is', value: 'x' })).toBe(
      'unknown thing is x',
    );
  });
});
