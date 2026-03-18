import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, SafeAreaView, StatusBar, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LoginScreen } from './src/screens/LoginScreen';
import { HousesScreen } from './src/screens/HousesScreen';
import { BookingsScreen } from './src/screens/BookingsScreen';
import { ProfileScreen } from './src/screens/ProfileScreen';
import { NotificationsScreen } from './src/screens/NotificationsScreen';
import { LandlordScreen } from './src/screens/LandlordScreen';
import { MessagesScreen } from './src/screens/MessagesScreen';
import { AdminScreen } from './src/screens/AdminScreen';
import { ApiClient } from './src/services/api';
import { clearStoredSession, clearStoredTab, loadStoredSession, loadStoredTab, saveStoredSession, saveStoredTab } from './src/services/sessionStorage';
import { AuthSession, TabKey } from './src/types';

export default function App() {
  const [session, setSession] = useState<AuthSession | null>(null);
  const [activeTab, setActiveTab] = useState<TabKey>('houses');
  const [booting, setBooting] = useState(true);

  const api = useMemo(() => new ApiClient(() => session?.token ?? null), [session]);

  useEffect(() => {
    const restoreSession = async () => {
      try {
        const storedSession = await loadStoredSession();
        const storedTab = await loadStoredTab();
        if (!storedSession) {
          return;
        }

        const bootstrapApi = new ApiClient(() => storedSession.token);
        const freshUser = await bootstrapApi.me();
        const nextSession = {
          token: storedSession.token,
          user: freshUser,
        };

        setSession(nextSession);
        setActiveTab(resolveActiveTab(nextSession, storedTab));
        await saveStoredSession(nextSession);
      } catch (_error) {
        await clearStoredSession();
        await clearStoredTab();
      } finally {
        setBooting(false);
      }
    };

    restoreSession();
  }, []);

  useEffect(() => {
    if (!session) {
      return;
    }

    saveStoredTab(activeTab).catch(() => {
      // The current tab is a convenience preference, so failure should stay silent.
    });
  }, [activeTab, session]);

  if (booting) {
    return (
      <SafeAreaView style={styles.bootShell}>
        <StatusBar barStyle="dark-content" />
        <ActivityIndicator color="#0f6174" size="large" />
        <Text style={styles.bootText}>Restoring your JoyNest workspace...</Text>
      </SafeAreaView>
    );
  }

  if (!session) {
    return (
      <>
        <StatusBar barStyle="dark-content" />
        <LoginScreen
          onLoggedIn={async (nextSession) => {
            await saveStoredSession(nextSession);
            setSession(nextSession);
            const nextTab = getDefaultTab(nextSession);
            setActiveTab(nextTab);
            await saveStoredTab(nextTab);
          }}
        />
      </>
    );
  }

  const isLandlord = session.user.user_type === 'landlord';
  const isAdmin = session.user.user_type === 'admin';
  const headerTitle = isAdmin ? 'Admin mobile workspace' : isLandlord ? 'Landlord mobile workspace' : 'Tenant mobile workspace';

  return (
    <SafeAreaView style={styles.shell}>
      <StatusBar barStyle="dark-content" />
      <View style={styles.header}>
        <View>
          <Text style={styles.kicker}>JoyNest App</Text>
          <Text style={styles.heading}>{headerTitle}</Text>
        </View>
        <TouchableOpacity
          style={styles.logoutButton}
          onPress={async () => {
            try {
              await api.logout();
            } catch (_error) {
              // Local session should still clear even if the API call fails.
            }
            await clearStoredSession();
            await clearStoredTab();
            setSession(null);
            setActiveTab('houses');
          }}
        >
          <Text style={styles.logoutText}>Log Out</Text>
        </TouchableOpacity>
      </View>

      <View style={styles.content}>
        {activeTab === 'houses' && <HousesScreen api={api} user={session.user} />}
        {activeTab === 'bookings' && <BookingsScreen api={api} user={session.user} />}
        {activeTab === 'landlord' && <LandlordScreen api={api} user={session.user} />}
        {activeTab === 'admin' && <AdminScreen api={api} user={session.user} />}
        {activeTab === 'messages' && <MessagesScreen api={api} user={session.user} />}
        {activeTab === 'notifications' && <NotificationsScreen api={api} user={session.user} onNavigate={setActiveTab} />}
        {activeTab === 'profile' && <ProfileScreen api={api} user={session.user} />}
      </View>

      <View style={styles.tabBar}>
        <TabButton label="Houses" active={activeTab === 'houses'} onPress={() => setActiveTab('houses')} />
        {isAdmin ? (
          <TabButton label="Admin" active={activeTab === 'admin'} onPress={() => setActiveTab('admin')} />
        ) : isLandlord ? (
          <TabButton label="Manage" active={activeTab === 'landlord'} onPress={() => setActiveTab('landlord')} />
        ) : (
          <TabButton label="Bookings" active={activeTab === 'bookings'} onPress={() => setActiveTab('bookings')} />
        )}
        <TabButton label="Messages" active={activeTab === 'messages'} onPress={() => setActiveTab('messages')} />
        <TabButton label="Alerts" active={activeTab === 'notifications'} onPress={() => setActiveTab('notifications')} />
        <TabButton label="Profile" active={activeTab === 'profile'} onPress={() => setActiveTab('profile')} />
      </View>
    </SafeAreaView>
  );
}

function getDefaultTab(session: AuthSession): TabKey {
  if (session.user.user_type === 'landlord') {
    return 'landlord';
  }

  if (session.user.user_type === 'admin') {
    return 'admin';
  }

  return 'houses';
}

function resolveActiveTab(session: AuthSession, storedTab: TabKey | null): TabKey {
  if (!storedTab) {
    return getDefaultTab(session);
  }

  if (storedTab === 'landlord' && session.user.user_type !== 'landlord') {
    return getDefaultTab(session);
  }

  if (storedTab === 'admin' && session.user.user_type !== 'admin') {
    return getDefaultTab(session);
  }

  if (storedTab === 'bookings' && session.user.user_type !== 'tenant') {
    return getDefaultTab(session);
  }

  return storedTab;
}

function TabButton({ label, active, onPress }: { label: string; active: boolean; onPress: () => void }) {
  return (
    <TouchableOpacity style={[styles.tabButton, active && styles.tabButtonActive]} onPress={onPress}>
      <Text style={[styles.tabButtonText, active && styles.tabButtonTextActive]}>{label}</Text>
    </TouchableOpacity>
  );
}

  const styles = StyleSheet.create({
  bootShell: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    gap: 14,
    backgroundColor: '#f4efe7',
  },
  bootText: {
    color: '#164d5c',
    fontSize: 16,
    fontWeight: '700',
  },
  shell: {
    flex: 1,
    backgroundColor: '#f4efe7',
  },
  header: {
    paddingHorizontal: 20,
    paddingVertical: 16,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    backgroundColor: 'rgba(255,250,246,0.92)',
    borderBottomWidth: 1,
    borderBottomColor: 'rgba(15,97,116,0.08)',
  },
  kicker: {
    color: '#f58a07',
    fontSize: 12,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
  },
  heading: {
    color: '#164d5c',
    marginTop: 4,
    fontSize: 18,
    fontWeight: '800',
  },
  logoutButton: {
    backgroundColor: '#0f6174',
    borderRadius: 14,
    paddingHorizontal: 14,
    paddingVertical: 10,
  },
  logoutText: {
    color: '#fff',
    fontWeight: '700',
  },
  content: {
    flex: 1,
  },
  tabBar: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    padding: 12,
    gap: 8,
    backgroundColor: 'rgba(255,250,246,0.96)',
    borderTopWidth: 1,
    borderTopColor: 'rgba(15,97,116,0.08)',
  },
  tabButton: {
    minWidth: '30%',
    flexGrow: 1,
    paddingVertical: 14,
    borderRadius: 16,
    backgroundColor: '#f7f3ec',
    alignItems: 'center',
  },
  tabButtonActive: {
    backgroundColor: '#0f6174',
  },
  tabButtonText: {
    color: '#164d5c',
    fontWeight: '700',
  },
  tabButtonTextActive: {
    color: '#fff',
  },
});
