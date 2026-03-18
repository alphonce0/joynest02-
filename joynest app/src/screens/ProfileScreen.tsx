import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ApiClient } from '../services/api';
import { User } from '../types';

export function ProfileScreen({ api, user }: { api: ApiClient; user: User }) {
  const [profile, setProfile] = useState<User>(user);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const loadProfile = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
      const nextUser = await api.me();
      setProfile(nextUser);
    } catch (profileError) {
      setError(profileError instanceof Error ? profileError.message : 'Unable to load profile.');
    } finally {
      setRefreshing(false);
      if (!asRefresh) {
        setLoading(false);
      }
    }
  };

  useEffect(() => {
    loadProfile();
  }, []);

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator color="#0f6174" size="large" />
      </View>
    );
  }

  return (
    <ScrollView
      style={styles.shell}
      contentContainerStyle={styles.content}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadProfile(true)} />}
    >
      <View style={styles.headerRow}>
        <View style={{ flex: 1 }}>
          <Text style={styles.kicker}>Account</Text>
          <Text style={styles.title}>{profile.name}</Text>
        </View>
        <Pressable style={styles.refreshButton} onPress={() => loadProfile(true)} disabled={refreshing}>
          <Text style={styles.refreshButtonText}>{refreshing ? 'Refreshing...' : 'Refresh'}</Text>
        </Pressable>
      </View>
      {error ? <Text style={styles.error}>{error}</Text> : null}

      <View style={styles.summaryRow}>
        <SummaryCard label="Role" value={profile.user_type} />
        <SummaryCard label="Subscription" value={profile.subscription_status || 'standard'} />
      </View>

      <View style={styles.card}>
        <Text style={styles.label}>Email</Text>
        <Text style={styles.value}>{profile.email}</Text>

        <Text style={styles.label}>Phone</Text>
        <Text style={styles.value}>{profile.phone || 'Not set yet'}</Text>

        <Text style={styles.label}>Role</Text>
        <Text style={styles.value}>{profile.user_type}</Text>

        <Text style={styles.label}>Subscription</Text>
        <Text style={styles.value}>{profile.subscription_status || 'Not available'}</Text>
      </View>

      <View style={styles.card}>
        <Text style={styles.sectionTitle}>Mobile workspace</Text>
        <Text style={styles.helperText}>Pull down to refresh your account details whenever backend changes are made.</Text>
        <Text style={styles.helperText}>Your visible tabs and actions depend on the current role returned by the API.</Text>
      </View>
    </ScrollView>
  );
}

function SummaryCard({ label, value }: { label: string; value: string }) {
  return (
    <View style={styles.summaryCard}>
      <Text style={styles.summaryLabel}>{label}</Text>
      <Text style={styles.summaryValue}>{value}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  centered: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
  },
  shell: {
    flex: 1,
    backgroundColor: '#f4efe7',
  },
  content: {
    padding: 18,
    gap: 16,
  },
  headerRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  kicker: {
    color: '#f58a07',
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 1.1,
    fontSize: 12,
  },
  title: {
    marginTop: 6,
    color: '#164d5c',
    fontSize: 28,
    fontWeight: '800',
  },
  refreshButton: {
    minHeight: 44,
    borderRadius: 14,
    backgroundColor: '#0f6174',
    paddingHorizontal: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  refreshButtonText: {
    color: '#fff',
    fontWeight: '800',
  },
  summaryRow: {
    flexDirection: 'row',
    gap: 12,
  },
  summaryCard: {
    flex: 1,
    borderRadius: 20,
    backgroundColor: 'rgba(255,251,247,0.94)',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.12)',
    padding: 16,
  },
  summaryLabel: {
    color: '#5f7077',
    textTransform: 'uppercase',
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 1,
  },
  summaryValue: {
    marginTop: 8,
    color: '#164d5c',
    fontSize: 18,
    fontWeight: '800',
    textTransform: 'capitalize',
  },
  card: {
    borderRadius: 24,
    backgroundColor: 'rgba(255,251,247,0.94)',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.12)',
    padding: 20,
  },
  label: {
    marginTop: 14,
    color: '#5f7077',
    textTransform: 'uppercase',
    fontSize: 12,
    fontWeight: '800',
    letterSpacing: 1,
  },
  value: {
    marginTop: 6,
    color: '#164d5c',
    fontSize: 18,
    fontWeight: '700',
  },
  error: {
    color: '#a12f2f',
    fontWeight: '700',
  },
  sectionTitle: {
    color: '#164d5c',
    fontSize: 20,
    fontWeight: '800',
  },
  helperText: {
    marginTop: 10,
    color: '#5f7077',
    lineHeight: 22,
  },
});
