import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Modal, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiClient } from '../services/api';
import { NotificationItem, TabKey, User } from '../types';

type NotificationFilter = 'all' | 'unread' | 'booking' | 'message' | 'account';

export function NotificationsScreen({ api, user, onNavigate }: { api: ApiClient; user: User; onNavigate: (tab: TabKey) => void }) {
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState<NotificationFilter>('all');
  const [selectedNotification, setSelectedNotification] = useState<NotificationItem | null>(null);

  const loadNotifications = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
      setNotifications(await api.myNotifications());
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load notifications.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  useEffect(() => {
    loadNotifications();
  }, []);

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator color="#0f6174" size="large" />
      </View>
    );
  }

  const unreadCount = notifications.filter((item) => !item.is_read).length;
  const filteredNotifications = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    return notifications.filter((item) => {
      const normalizedType = item.type.toLowerCase();
      const matchesQuery =
        normalizedQuery === '' ||
        item.message.toLowerCase().includes(normalizedQuery) ||
        normalizedType.includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      switch (filter) {
        case 'unread':
          return !item.is_read;
        case 'booking':
          return normalizedType.includes('booking') || normalizedType.includes('contract');
        case 'message':
          return normalizedType.includes('message') || normalizedType.includes('chat');
        case 'account':
          return normalizedType.includes('admin') || normalizedType.includes('landlord') || normalizedType.includes('subscription');
        default:
          return true;
      }
    });
  }, [filter, notifications, query]);

  const bookingCount = notifications.filter((item) => item.type.toLowerCase().includes('booking') || item.type.toLowerCase().includes('contract')).length;
  const messageCount = notifications.filter((item) => item.type.toLowerCase().includes('message') || item.type.toLowerCase().includes('chat')).length;

  const openRelatedArea = (item: NotificationItem) => {
    const type = item.type.toLowerCase();
    if (type.includes('message') || type.includes('chat')) {
      onNavigate('messages');
      return;
    }

    if (type.includes('booking') || type.includes('contract')) {
      if (user.user_type === 'landlord') {
        onNavigate('landlord');
      } else if (user.user_type === 'admin') {
        onNavigate('admin');
      } else {
        onNavigate('bookings');
      }
      return;
    }

    if (type.includes('admin') && user.user_type === 'admin') {
      onNavigate('admin');
      return;
    }

    onNavigate('profile');
  };

  return (
    <>
      <FlatList
        data={filteredNotifications}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadNotifications(true)} />}
        contentContainerStyle={styles.listContent}
        ListHeaderComponent={
          <View style={styles.header}>
            <Text style={styles.kicker}>{user.user_type} alerts</Text>
            <Text style={styles.title}>System notifications</Text>
            <Text style={styles.meta}>{notifications.length} total | {unreadCount} unread</Text>
            <View style={styles.summaryRow}>
              <SummaryCard label="Bookings" value={String(bookingCount)} />
              <SummaryCard label="Messages" value={String(messageCount)} />
            </View>
            <TextInput
              style={styles.searchInput}
              value={query}
              onChangeText={setQuery}
              placeholder="Search by type or message"
              placeholderTextColor="#8a979c"
            />
            <View style={styles.filterRow}>
              {([
                ['all', 'All'],
                ['unread', 'Unread'],
                ['booking', 'Bookings'],
                ['message', 'Messages'],
                ['account', 'Account'],
              ] as const).map(([value, label]) => (
                <Pressable key={value} style={[styles.filterChip, filter === value && styles.filterChipActive]} onPress={() => setFilter(value)}>
                  <Text style={[styles.filterChipText, filter === value && styles.filterChipTextActive]}>{label}</Text>
                </Pressable>
              ))}
            </View>
            {error ? <Text style={styles.error}>{error}</Text> : null}
          </View>
        }
        renderItem={({ item }) => (
          <Pressable style={[styles.card, !item.is_read && styles.cardUnread]} onPress={() => setSelectedNotification(item)}>
            <Text style={styles.type}>{item.type.replace(/_/g, ' ')}</Text>
            <Text style={styles.message}>{item.message}</Text>
            <Text style={styles.date}>{new Date(item.created_at).toLocaleString()}</Text>
            <Pressable style={styles.actionButton} onPress={() => openRelatedArea(item)}>
              <Text style={styles.actionButtonText}>Open Related Area</Text>
            </Pressable>
          </Pressable>
        )}
        ListEmptyComponent={
          <View style={styles.centered}>
            <Text style={styles.emptyTitle}>{notifications.length ? 'No notifications match your search' : 'No notifications yet'}</Text>
            <Text style={styles.emptyText}>
              {notifications.length ? 'Try another filter or search phrase.' : 'Booking, message, and contract alerts will appear here.'}
            </Text>
          </View>
        }
      />

      <Modal visible={selectedNotification !== null} animationType="slide" onRequestClose={() => setSelectedNotification(null)}>
        <View style={styles.modalShell}>
          <View style={styles.modalHeader}>
            <View style={{ flex: 1 }}>
              <Text style={styles.modalTitle}>{selectedNotification?.type.replace(/_/g, ' ')}</Text>
              <Text style={styles.meta}>{selectedNotification ? new Date(selectedNotification.created_at).toLocaleString() : ''}</Text>
            </View>
            <Pressable style={styles.closeButton} onPress={() => setSelectedNotification(null)}>
              <Text style={styles.closeText}>Close</Text>
            </Pressable>
          </View>
          {selectedNotification ? (
            <View style={styles.modalContent}>
              <Text style={styles.message}>{selectedNotification.message}</Text>
              <Text style={styles.meta}>Reference: {selectedNotification.reference_id || 'Not available'}</Text>
              <Text style={styles.meta}>Status: {selectedNotification.is_read ? 'read' : 'unread'}</Text>
              <Pressable style={styles.actionButton} onPress={() => openRelatedArea(selectedNotification)}>
                <Text style={styles.actionButtonText}>Open Related Area</Text>
              </Pressable>
            </View>
          ) : null}
        </View>
      </Modal>
    </>
  );
}

function SummaryCard({ label, value }: { label: string; value: string }) {
  return (
    <View style={styles.summaryCard}>
      <Text style={styles.summaryValue}>{value}</Text>
      <Text style={styles.summaryLabel}>{label}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  centered: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    padding: 24,
  },
  listContent: {
    padding: 18,
    gap: 14,
  },
  header: {
    marginBottom: 8,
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
    fontSize: 24,
    fontWeight: '800',
  },
  meta: {
    marginTop: 8,
    color: '#5f7077',
  },
  error: {
    marginTop: 10,
    color: '#a12f2f',
    fontWeight: '700',
  },
  summaryRow: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 14,
  },
  summaryCard: {
    flex: 1,
    borderRadius: 18,
    backgroundColor: 'rgba(255,251,247,0.94)',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.12)',
    padding: 14,
  },
  summaryValue: {
    color: '#164d5c',
    fontSize: 22,
    fontWeight: '800',
  },
  summaryLabel: {
    color: '#5f7077',
    marginTop: 6,
    fontWeight: '700',
  },
  searchInput: {
    marginTop: 14,
    minHeight: 52,
    borderRadius: 16,
    backgroundColor: '#fffdfb',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.18)',
    paddingHorizontal: 14,
    paddingVertical: 12,
    color: '#164d5c',
  },
  filterRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    marginTop: 12,
  },
  filterChip: {
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: 999,
    backgroundColor: '#f2ece3',
  },
  filterChipActive: {
    backgroundColor: '#0f6174',
  },
  filterChipText: {
    color: '#164d5c',
    fontWeight: '700',
    textTransform: 'capitalize',
  },
  filterChipTextActive: {
    color: '#fff',
  },
  card: {
    borderRadius: 22,
    backgroundColor: 'rgba(255,251,247,0.94)',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.12)',
    padding: 16,
  },
  cardUnread: {
    borderColor: 'rgba(245,138,7,0.45)',
    backgroundColor: '#fff8ef',
  },
  type: {
    color: '#0f6174',
    fontWeight: '800',
    textTransform: 'capitalize',
  },
  message: {
    marginTop: 8,
    color: '#164d5c',
    lineHeight: 21,
  },
  date: {
    marginTop: 10,
    color: '#5f7077',
    fontSize: 12,
    fontWeight: '600',
  },
  actionButton: {
    marginTop: 12,
    minHeight: 42,
    borderRadius: 14,
    backgroundColor: '#0f6174',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 14,
  },
  actionButtonText: {
    color: '#fff',
    fontWeight: '800',
  },
  emptyTitle: {
    color: '#164d5c',
    fontSize: 22,
    fontWeight: '800',
    textAlign: 'center',
  },
  emptyText: {
    color: '#5f7077',
    marginTop: 10,
    textAlign: 'center',
    lineHeight: 22,
  },
  modalShell: {
    flex: 1,
    backgroundColor: '#f4efe7',
  },
  modalHeader: {
    padding: 18,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: 'rgba(255,250,246,0.96)',
  },
  modalTitle: {
    color: '#164d5c',
    fontSize: 22,
    fontWeight: '800',
    textTransform: 'capitalize',
  },
  closeButton: {
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: 14,
    backgroundColor: '#0f6174',
  },
  closeText: {
    color: '#fff',
    fontWeight: '800',
  },
  modalContent: {
    padding: 18,
    gap: 12,
  },
});
