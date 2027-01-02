import type { Me } from '../lib/api';
import { usableSomewhere } from '../lib/modules';
import { simpleRoles, type NavItem } from './navigation';

/** Staff get the short menu and the simple home (Sprint 57B). */
export function isSimple(me: Me | undefined): boolean {
  if (!me || me.permissions?.owner) return false;
  return me.memberships.length > 0 && me.memberships.every((m) => simpleRoles.includes(m.role));
}

/** Can this person use this item somewhere? (permission, module and group-wide pages) */
export function usableItem(me: Me | undefined, i: NavItem): boolean {
  return (
    (!i.testServer || Boolean(me?.test_server)) &&
    // Group-wide pages (go live, copy set-up) only for the owner and group roles.
    (!i.groupWide ||
      Boolean(
        me?.permissions?.owner || (i.permission && me?.permissions?.group.includes(i.permission)),
      )) &&
    usableSomewhere(me, i.permission, i.module)
  );
}
