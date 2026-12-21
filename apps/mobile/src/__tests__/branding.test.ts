import type { ApiClient } from '@uwh/api-client';
import { companies, workspaceBranding } from '@/lib/branding';

function client(body: unknown): ApiClient {
  return { GET: async () => ({ data: body }) } as unknown as ApiClient;
}

describe('branding', () => {
  it('leaves archived companies out of the switcher', async () => {
    const list = await companies(
      client({
        data: [
          { id: 'a', name: 'Ekasi', archived: false },
          { id: 'b', name: 'Old Co', archived: true },
        ],
      }),
    );
    expect(list.map((c) => c.name)).toEqual(['Ekasi']);
  });

  it('reads the sign-in branding of this address', async () => {
    const branding = await workspaceBranding(
      client({
        data: {
          name: 'Gatsheni',
          company: { id: 'a', name: 'Ekasi', brand_color: '#2563EB', logo_url: null, wording: {} },
        },
      }),
    );
    expect(branding?.company?.brand_color).toBe('#2563EB');
  });
});
