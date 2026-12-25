import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { icsFor, rand, type PublicPage, type Slots } from '../../lib/bookings';
import { PublicBookingPage } from './PublicBookingPage';

afterEach(() => vi.unstubAllGlobals());

const page: PublicPage = {
  company: { id: 'c1', name: 'Ekasi iT Solutions', color: '#0f766e', logo: null },
  intro: 'Book a time that suits you.',
  phone_required: true,
  choose_staff: false,
  days_ahead: 30,
  services: [
    {
      id: 's1',
      name: 'Laptop repair check',
      description: 'We look and quote first',
      minutes: 60,
      price_minor: 45_000,
      place: 'ours',
      staff: [],
    },
  ],
};

describe('booking words', () => {
  it('shows prices in rand and makes a calendar file', () => {
    expect(rand(45_000)).toBe('R 450');
    expect(rand(45_050)).toBe('R 450.50');
    const ics = decodeURIComponent(
      icsFor({
        service: 'Laptop repair check',
        starts_at: '2027-02-01T08:00:00+00:00',
        minutes: 60,
        company: { name: 'Ekasi' },
        address: null,
      }),
    );
    expect(ics).toContain('DTSTART:20270201T080000Z');
    expect(ics).toContain('DTEND:20270201T090000Z');
  });
});

describe('the public booking page', () => {
  it('books in four steps: what, day and time, details, done', async () => {
    let sent: Record<string, unknown> | undefined;
    const slots: Slots = {
      days: ['2027-02-01', '2027-02-02'],
      date: '2027-02-01',
      slots: [
        { time: '10:00', at: '2027-02-01T08:00:00+00:00' },
        { time: '10:30', at: '2027-02-01T08:30:00+00:00' },
      ],
    };
    mockApi({
      'GET /book/c1': () => json({ data: page }),
      'GET /book/c1/slots': () => json({ data: slots }),
      'POST /book/c1': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: {
              service: 'Laptop repair check',
              service_id: 's1',
              starts_at: slots.slots[0]!.at,
              minutes: 60,
              status: 'booked',
              with: 'Sipho',
              name: 'Thandi',
              address: null,
              company: page.company,
              can_change: true,
              manage_url: 'http://g/booking/abc',
            },
          },
          201,
        );
      },
    });
    renderRoutes([at('/book/:companyId', <PublicBookingPage />)], '/book/c1');
    await userEvent.click(await screen.findByRole('button', { name: /Laptop repair check/ }));
    await userEvent.click(await screen.findByRole('radio', { name: '10:00' }));
    await userEvent.type(screen.getByLabelText('Your name'), 'Thandi Mokoena');
    await userEvent.type(screen.getByLabelText('Cell number'), '082 555 0101');
    await userEvent.click(screen.getByRole('button', { name: 'Book' }));
    expect(await screen.findByRole('heading', { name: 'You’re booked' })).toBeInTheDocument();
    expect(sent).toMatchObject({
      service_id: 's1',
      at: '2027-02-01T08:00:00+00:00',
      name: 'Thandi Mokoena',
      phone: '082 555 0101',
    });
    expect(screen.getByRole('link', { name: /Add to my calendar/ })).toHaveAttribute(
      'download',
      'booking.ics',
    );
    expect(screen.getByRole('link', { name: 'Move or cancel this booking' })).toHaveAttribute(
      'href',
      'http://g/booking/abc',
    );
  });
});
