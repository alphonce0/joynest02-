import * as SecureStore from 'expo-secure-store';
import { AuthSession, TabKey } from '../types';

const SESSION_KEY = 'joynest.auth.session';
const TAB_KEY = 'joynest.ui.activeTab';

export async function loadStoredSession(): Promise<AuthSession | null> {
  const rawSession = await SecureStore.getItemAsync(SESSION_KEY);
  if (!rawSession) {
    return null;
  }

  try {
    return JSON.parse(rawSession) as AuthSession;
  } catch (_error) {
    await SecureStore.deleteItemAsync(SESSION_KEY);
    return null;
  }
}

export function saveStoredSession(session: AuthSession): Promise<void> {
  return SecureStore.setItemAsync(SESSION_KEY, JSON.stringify(session));
}

export function clearStoredSession(): Promise<void> {
  return SecureStore.deleteItemAsync(SESSION_KEY);
}

export async function loadStoredTab(): Promise<TabKey | null> {
  const rawTab = await SecureStore.getItemAsync(TAB_KEY);
  if (!rawTab) {
    return null;
  }

  if (['houses', 'bookings', 'landlord', 'admin', 'messages', 'notifications', 'profile'].includes(rawTab)) {
    return rawTab as TabKey;
  }

  await SecureStore.deleteItemAsync(TAB_KEY);
  return null;
}

export function saveStoredTab(tab: TabKey): Promise<void> {
  return SecureStore.setItemAsync(TAB_KEY, tab);
}

export function clearStoredTab(): Promise<void> {
  return SecureStore.deleteItemAsync(TAB_KEY);
}
