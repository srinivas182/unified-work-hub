/** Ideas and issues (ADR-0033). */
export interface FeedbackItem {
  id: string;
  kind: 'idea' | 'issue';
  title: string;
  details: string | null;
  page: string | null;
  by: string | null;
  status: 'new' | 'planned' | 'working' | 'done' | 'declined';
  reply: string | null;
  votes: number;
  voted: boolean;
  created_at: string | null;
}

export const statusName: Record<FeedbackItem['status'], string> = {
  new: 'New',
  planned: 'Planned',
  working: 'Being worked on',
  done: 'Done',
  declined: 'Not planned',
};
