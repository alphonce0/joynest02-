import React, { useMemo, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { API_BASE_URL } from '../config';
import { ApiClient } from '../services/api';
import { AuthSession } from '../types';

const QUICK_ACCOUNTS = [
  { label: 'Tenant', email: 'tenant@joynest.local', password: 'Password@123' },
  { label: 'Landlord', email: 'landlord@joynest.local', password: 'Password@123' },
  { label: 'Admin', email: 'admin@joynest.local', password: 'Password@123' },
];

export function LoginScreen({ onLoggedIn }: { onLoggedIn: (session: AuthSession) => void }) {
  const api = useMemo(() => new ApiClient(() => null), []);
  const [email, setEmail] = useState('landlord@joynest.local');
  const [password, setPassword] = useState('Password@123');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleLogin = async () => {
    try {
      setLoading(true);
      setError(null);
      const session = await api.login(email.trim(), password);
      onLoggedIn(session);
    } catch (loginError) {
      setError(loginError instanceof Error ? loginError.message : 'Login failed.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.shell}>
      <View style={styles.card}>
        <Text style={styles.kicker}>JoyNest Mobile</Text>
        <Text style={styles.title}>Android and iPhone starter app</Text>
        <Text style={styles.description}>
          Sign in through the new API layer. This first version is already connected to the current PHP backend.
        </Text>

        <View style={styles.quickRow}>
          {QUICK_ACCOUNTS.map((account) => (
            <Pressable
              key={account.label}
              style={styles.quickChip}
              onPress={() => {
                setEmail(account.email);
                setPassword(account.password);
                setError(null);
              }}
            >
              <Text style={styles.quickChipText}>{account.label}</Text>
            </Pressable>
          ))}
        </View>

        <View style={styles.field}>
          <Text style={styles.label}>Email</Text>
          <TextInput value={email} onChangeText={setEmail} autoCapitalize="none" keyboardType="email-address" style={styles.input} />
        </View>

        <View style={styles.field}>
          <Text style={styles.label}>Password</Text>
          <TextInput value={password} onChangeText={setPassword} secureTextEntry style={styles.input} />
        </View>

        {error ? <Text style={styles.error}>{error}</Text> : null}

        <Pressable style={styles.button} onPress={handleLogin} disabled={loading}>
          {loading ? <ActivityIndicator color="#fff" /> : <Text style={styles.buttonText}>Login</Text>}
        </Pressable>

        <Text style={styles.note}>
          Connected to: {API_BASE_URL}
        </Text>
        <Text style={styles.note}>
          On a real phone, set `EXPO_PUBLIC_API_BASE_URL` or update `src/config.ts` to your computer&apos;s LAN IP.
        </Text>
      </View>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  shell: {
    flex: 1,
    justifyContent: 'center',
    padding: 20,
    backgroundColor: '#f4efe7',
  },
  card: {
    backgroundColor: 'rgba(255,251,247,0.94)',
    borderRadius: 28,
    padding: 24,
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.12)',
  },
  kicker: {
    color: '#f58a07',
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
    fontSize: 12,
  },
  title: {
    marginTop: 8,
    color: '#164d5c',
    fontSize: 28,
    fontWeight: '800',
  },
  description: {
    marginTop: 10,
    color: '#5f7077',
    lineHeight: 22,
  },
  quickRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    marginTop: 18,
  },
  quickChip: {
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: 999,
    backgroundColor: '#f2ece3',
  },
  quickChipText: {
    color: '#164d5c',
    fontWeight: '800',
  },
  field: {
    marginTop: 18,
  },
  label: {
    color: '#164d5c',
    fontWeight: '700',
    marginBottom: 8,
  },
  input: {
    minHeight: 52,
    borderRadius: 16,
    backgroundColor: '#fffdfb',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.18)',
    paddingHorizontal: 14,
    color: '#164d5c',
  },
  button: {
    marginTop: 22,
    minHeight: 54,
    borderRadius: 16,
    backgroundColor: '#0f6174',
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttonText: {
    color: '#fff',
    fontSize: 16,
    fontWeight: '800',
  },
  error: {
    marginTop: 14,
    color: '#a12f2f',
    fontWeight: '700',
  },
  note: {
    marginTop: 12,
    color: '#5f7077',
    lineHeight: 20,
  },
});
