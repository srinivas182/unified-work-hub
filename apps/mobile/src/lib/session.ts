import * as SecureStore from 'expo-secure-store';
import { randomUUID } from 'expo-crypto';
import { Platform } from 'react-native';

/**
 * Sign-in state kept in the phone's secure storage (Keychain / Keystore),
 * never in plain app storage (ADR-0014).
 */
export interface Tokens {
  access_token: string;
  refresh_token: string;
  expires_in: number;
}

export interface KeyValueStore {
  get(key: string): Promise<string | null>;
  set(key: string, value: string): Promise<void>;
  remove(key: string): Promise<void>;
}

const phoneStore: KeyValueStore = {
  get: (key) => SecureStore.getItemAsync(key),
  set: (key, value) => SecureStore.setItemAsync(key, value),
  remove: (key) => SecureStore.deleteItemAsync(key),
};

/**
 * The web build (used for screen previews and demos, Sprint 53F) has no Keychain, so it
 * keeps sign-in for the open tab only (sessionStorage): closing the tab signs out.
 */
const tabStore: KeyValueStore = {
  get: async (key) => globalThis.sessionStorage?.getItem(key) ?? null,
  set: async (key, value) => globalThis.sessionStorage?.setItem(key, value),
  remove: async (key) => globalThis.sessionStorage?.removeItem(key),
};

export const secureStore: KeyValueStore = Platform.OS === 'web' ? tabStore : phoneStore;

const KEYS = {
  host: 'uwh.workspace_host',
  access: 'uwh.access_token',
  refresh: 'uwh.refresh_token',
  device: 'uwh.device_id',
  company: 'uwh.active_company',
} as const;

export class Session {
  constructor(private readonly store: KeyValueStore = secureStore) {}

  workspaceHost(): Promise<string | null> {
    return this.store.get(KEYS.host);
  }

  async setWorkspaceHost(host: string): Promise<void> {
    await this.store.set(KEYS.host, host);
  }

  accessToken(): Promise<string | null> {
    return this.store.get(KEYS.access);
  }

  refreshToken(): Promise<string | null> {
    return this.store.get(KEYS.refresh);
  }

  async saveTokens(tokens: Tokens): Promise<void> {
    await this.store.set(KEYS.access, tokens.access_token);
    await this.store.set(KEYS.refresh, tokens.refresh_token);
  }

  async clearTokens(): Promise<void> {
    await this.store.remove(KEYS.access);
    await this.store.remove(KEYS.refresh);
  }

  /** The company chosen in the switcher (mobile switches in place, ADR-0018). */
  activeCompanyId(): Promise<string | null> {
    return this.store.get(KEYS.company);
  }

  async setActiveCompanyId(id: string): Promise<void> {
    await this.store.set(KEYS.company, id);
  }

  /** A random id for this installation, shown to the API as the device. */
  async deviceId(): Promise<string> {
    const existing = await this.store.get(KEYS.device);
    if (existing) return existing;
    const id = `${randomUUID()}-${randomUUID()}`.replaceAll('-', '');
    await this.store.set(KEYS.device, id);
    return id;
  }
}
