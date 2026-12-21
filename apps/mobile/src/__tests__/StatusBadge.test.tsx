import { render, screen } from '@testing-library/react-native';
import { StatusBadge } from '@/components/StatusBadge';

describe('StatusBadge', () => {
  it('shows a text label, not colour alone', async () => {
    await render(<StatusBadge status="escalated" />);
    expect(screen.getByText(/Escalated/)).toBeTruthy();
  });
});
