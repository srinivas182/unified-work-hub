import { receiveEmail, type IncomingEmail } from './email';
import type { Env } from './router';

/**
 * Inbound email for the single-server test environment (infra/single-host): the same
 * receiving code as the full edge (email.ts), with one cell and no routing table.
 * Cloudflare Email Routing sends every address at in.<PLATFORM_DOMAIN> here; the worker
 * checks the address's shape, signs the email with the edge key and posts it to the
 * server, which finds the mailbox by the address's token (or bounces it).
 */
export interface SingleCellEnv {
  /** e.g. `unifiedworkhub.co.za`. */
  PLATFORM_DOMAIN: string;
  /** The server's UWH_EDGE_KEY (a Worker secret). */
  EDGE_KEY: string;
  /** Any https address the server answers on, e.g. `https://app.unifiedworkhub.co.za`. */
  CELL_ORIGIN: string;
}

/** The full edge's environment, with every workspace on the one server. */
export function singleCellEnv(env: SingleCellEnv): Env {
  if (!env.CELL_ORIGIN.startsWith('https://'))
    throw new Error('CELL_ORIGIN must be an https address.');
  return {
    PLATFORM_DOMAIN: env.PLATFORM_DOMAIN,
    EDGE_KEY: env.EDGE_KEY,
    ROUTES: { get: async () => ({ cell: 'test', group: '' }) } as unknown as KVNamespace,
    CELLS: JSON.stringify({ test: env.CELL_ORIGIN }),
    DEFAULT_CELL: 'test',
    CONTROL_PLANE_ORIGIN: env.CELL_ORIGIN,
    WEB_ORIGIN: env.CELL_ORIGIN,
  };
}

export default {
  async email(message: IncomingEmail, env: SingleCellEnv): Promise<void> {
    await receiveEmail(message, singleCellEnv(env));
  },
};
