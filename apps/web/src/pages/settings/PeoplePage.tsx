import { InvitationsCard } from './people/InvitationsCard';
import { InviteCard } from './people/InviteCard';
import { InviteLinksCard } from './people/InviteLinksCard';
import { PeopleList } from './people/PeopleList';
import { DataRequestsCard } from './privacy/DataRequestsCard';

/** Everyone in the group you may see, plus the ways to bring more people in. */
export function PeoplePage() {
  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6">
      <h1 className="text-2xl font-bold">People</h1>
      <DataRequestsCard />
      <PeopleList />
      <InviteCard />
      <InviteLinksCard />
      <InvitationsCard />
    </div>
  );
}
