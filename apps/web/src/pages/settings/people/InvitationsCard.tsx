import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Send as SendIcon } from 'lucide-react';
import { Button, Card, EmptyState } from '../../../components/ui';
import { api, unwrap, useMe } from '../../../lib/api';
import { can, memberCompanies } from '../../../lib/permissions';
import { companyNameOf } from './shared';

interface Invitation {
  id: string;
  company_id: string;
  email: string | null;
  phone: string | null;
  hidden_fields: string[];
  role: string;
  status: 'pending' | 'accepted' | 'cancelled' | 'expired';
  expires_at: string;
}

const statusLabel: Record<Invitation['status'], string> = {
  pending: 'Waiting',
  accepted: 'Joined',
  cancelled: 'Cancelled',
  expired: 'Expired',
};

export function InvitationsCard() {
  const me = useMe();
  const queryClient = useQueryClient();
  const companies = memberCompanies(me.data);
  const invitations = useQuery({
    queryKey: ['invitations'],
    queryFn: async () =>
      (unwrap(await api.GET('/invitations')) as unknown as { data: Invitation[] }).data,
  });
  if (!can(me.data, 'identity.invitation.view')) return null;

  return (
    <Card title="Invitations">
      {invitations.data && invitations.data.length === 0 ? (
        <EmptyState
          icon={SendIcon}
          title="No invitations yet"
          message="Invite your team above. They’ll appear here until they join."
        />
      ) : (
        <ul className="flex flex-col divide-y divide-border">
          {(invitations.data ?? []).map((i) => (
            <li key={i.id} className="flex items-center justify-between gap-3 py-2 text-sm">
              <span>
                {i.hidden_fields.length > 0 ? (
                  <span className="italic">Hidden</span>
                ) : (
                  (i.email ?? i.phone)
                )}
                <span className="block text-xs text-text-muted">
                  {companyNameOf(companies, i.company_id)}
                </span>
              </span>
              <span className="flex items-center gap-2">
                <span className="text-xs font-semibold">{statusLabel[i.status]}</span>
                {i.status === 'pending' &&
                can(me.data, 'identity.invitation.create', i.company_id) ? (
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() =>
                      void api
                        .DELETE('/invitations/{invitation}', {
                          params: { path: { invitation: i.id } },
                        })
                        .then(() => queryClient.invalidateQueries({ queryKey: ['invitations'] }))
                    }
                  >
                    Cancel
                  </Button>
                ) : null}
              </span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}
