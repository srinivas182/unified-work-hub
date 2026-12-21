import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Button, EmptyState, Field, StatusBadge } from './index';
import { ThemeProvider } from '../../theme/ThemeProvider';

describe('Button', () => {
  it('is disabled and busy while loading', () => {
    render(<Button loading>Save</Button>);
    const button = screen.getByRole('button', { name: 'Save' });
    expect(button).toBeDisabled();
    expect(button).toHaveAttribute('aria-busy', 'true');
  });

  it('calls onClick', async () => {
    let clicked = false;
    render(<Button onClick={() => (clicked = true)}>Go</Button>);
    await userEvent.click(screen.getByRole('button', { name: 'Go' }));
    expect(clicked).toBe(true);
  });
});

describe('StatusBadge', () => {
  it('shows a text label, not colour alone', () => {
    render(<StatusBadge status="at_risk" />);
    expect(screen.getByText('At risk')).toBeInTheDocument();
  });
});

describe('Field', () => {
  it('links the label, hint and error for screen readers', () => {
    render(<Field label="Company name" hint="As clients know it." error="Too short." />);
    const input = screen.getByLabelText('Company name');
    expect(input).toHaveAttribute('aria-invalid', 'true');
    expect(input.getAttribute('aria-describedby')).toContain('hint');
    expect(screen.getByRole('alert')).toHaveTextContent('Too short.');
  });
});

describe('EmptyState', () => {
  it('explains what goes here', () => {
    render(<EmptyState title="No jobs yet" message="New jobs will appear here." />);
    expect(screen.getByText('New jobs will appear here.')).toBeInTheDocument();
  });
});

describe('ThemeProvider', () => {
  it('applies company brand colour as a CSS variable', () => {
    const { container } = render(
      <ThemeProvider branding={{ primaryColor: '#7C3AED' }}>
        <span>Inside</span>
      </ThemeProvider>,
    );
    const wrapper = container.firstElementChild as HTMLElement;
    expect(wrapper.style.getPropertyValue('--uwh-color-brand')).toBe('#7C3AED');
  });
});
