import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Modal, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiClient } from '../services/api';
import { AdminBooking, AdminOverview, AdminUser, User } from '../types';

type AdminMode = 'overview' | 'users' | 'bookings';
type UserFilter = 'all' | 'tenant' | 'landlord' | 'admin';
type BookingFilter = 'all' | 'pending' | 'approved' | 'cancelled' | 'completed';

export function AdminScreen({ api, user }: { api: ApiClient; user: User }) {
  const [mode, setMode] = useState<AdminMode>('overview');
  const [overview, setOverview] = useState<AdminOverview | null>(null);
  const [users, setUsers] = useState<AdminUser[]>([]);
  const [userTotals, setUserTotals] = useState<Record<string, number>>({});
  const [bookings, setBookings] = useState<AdminBooking[]>([]);
  const [bookingTotals, setBookingTotals] = useState<Record<string, number>>({});
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [query, setQuery] = useState('');
  const [userFilter, setUserFilter] = useState<UserFilter>('all');
  const [bookingFilter, setBookingFilter] = useState<BookingFilter>('all');
  const [selectedUser, setSelectedUser] = useState<AdminUser | null>(null);
  const [selectedBooking, setSelectedBooking] = useState<AdminBooking | null>(null);

  const loadAdminData = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }

      const [nextOverview, nextUsers, nextBookings] = await Promise.all([
        api.adminOverview(),
        api.adminUsers(),
        api.adminBookings(),
      ]);

      setOverview(nextOverview);
      setUsers(nextUsers.users);
      setUserTotals(nextUsers.totals);
      setBookings(nextBookings.bookings);
      setBookingTotals(nextBookings.totals);

      if (selectedUser) {
        setSelectedUser(nextUsers.users.find((item) => item.id === selectedUser.id) ?? null);
      }
      if (selectedBooking) {
        setSelectedBooking(nextBookings.bookings.find((item) => item.id === selectedBooking.id) ?? null);
      }
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load admin workspace.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  useEffect(() => {
    if (user.user_type === 'admin') {
      loadAdminData();
    } else {
      setLoading(false);
    }
  }, []);

  const reload = async () => {
    await loadAdminData(true);
  };

  const updateRole = async (userId: number, role: 'tenant' | 'landlord' | 'admin') => {
    try {
      setError(null);
      await api.adminUserAction({ user_id: userId, action: 'promote', role });
      await reload();
    } catch (actionError) {
      setError(actionError instanceof Error ? actionError.message : 'Unable to update user role.');
    }
  };

  const deleteUser = async (userId: number) => {
    try {
      setError(null);
      await api.adminUserAction({ user_id: userId, action: 'delete' });
      if (selectedUser?.id === userId) {
        setSelectedUser(null);
      }
      await reload();
    } catch (actionError) {
      setError(actionError instanceof Error ? actionError.message : 'Unable to delete user.');
    }
  };

  const actOnBooking = async (bookingId: number, action: 'approve' | 'cancel') => {
    try {
      setError(null);
      await api.adminBookingAction({ booking_id: bookingId, action });
      await reload();
    } catch (actionError) {
      setError(actionError instanceof Error ? actionError.message : 'Unable to update booking.');
    }
  };

  const filteredUsers = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    return users.filter((item) => {
      const matchesQuery =
        normalizedQuery === '' ||
        item.name.toLowerCase().includes(normalizedQuery) ||
        item.email.toLowerCase().includes(normalizedQuery) ||
        (item.phone || '').toLowerCase().includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      return userFilter === 'all' ? true : item.user_type === userFilter;
    });
  }, [query, userFilter, users]);

  const filteredBookings = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    return bookings.filter((booking) => {
      const target = booking.room_name ? `${booking.room_name} ${booking.house_title}` : booking.house_title;
      const matchesQuery =
        normalizedQuery === '' ||
        booking.tenant_name.toLowerCase().includes(normalizedQuery) ||
        target.toLowerCase().includes(normalizedQuery) ||
        booking.location.toLowerCase().includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      return bookingFilter === 'all' ? true : booking.status === bookingFilter;
    });
  }, [bookings, bookingFilter, query]);

  if (user.user_type !== 'admin') {
    return (
      <View style={styles.centered}>
        <Text style={styles.emptyTitle}>Admin workspace</Text>
        <Text style={styles.emptyText}>This tab is available for admin accounts.</Text>
      </View>
    );
  }

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator color="#0f6174" size="large" />
      </View>
    );
  }

  return (
    <>
      <ScrollView
        contentContainerStyle={styles.content}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={reload} />}
      >
        <View style={styles.header}>
          <Text style={styles.kicker}>Admin center</Text>
          <Text style={styles.title}>Manage JoyNest from mobile</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
        </View>

        <View style={styles.modeRow}>
          {(['overview', 'users', 'bookings'] as const).map((item) => (
            <Pressable key={item} style={[styles.modeChip, mode === item && styles.modeChipActive]} onPress={() => setMode(item)}>
              <Text style={[styles.modeChipText, mode === item && styles.modeChipTextActive]}>{item}</Text>
            </Pressable>
          ))}
        </View>

        <TextInput
          style={styles.searchInput}
          value={query}
          onChangeText={setQuery}
          placeholder={mode === 'users' ? 'Search users by name, email, or phone' : mode === 'bookings' ? 'Search bookings by tenant or house' : 'Search recent activity'}
          placeholderTextColor="#8a979c"
        />

        {mode === 'users' ? (
          <View style={styles.filterRow}>
            {(['all', 'tenant', 'landlord', 'admin'] as const).map((value) => (
              <Pressable key={value} style={[styles.filterChip, userFilter === value && styles.filterChipActive]} onPress={() => setUserFilter(value)}>
                <Text style={[styles.filterChipText, userFilter === value && styles.filterChipTextActive]}>{value}</Text>
              </Pressable>
            ))}
          </View>
        ) : null}

        {mode === 'bookings' ? (
          <View style={styles.filterRow}>
            {(['all', 'pending', 'approved', 'cancelled', 'completed'] as const).map((value) => (
              <Pressable key={value} style={[styles.filterChip, bookingFilter === value && styles.filterChipActive]} onPress={() => setBookingFilter(value)}>
                <Text style={[styles.filterChipText, bookingFilter === value && styles.filterChipTextActive]}>{value}</Text>
              </Pressable>
            ))}
          </View>
        ) : null}

        {mode === 'overview' && overview ? (
          <>
            <View style={styles.summaryRow}>
              <SummaryCard label="Users" value={String(overview.total_users)} />
              <SummaryCard label="Houses" value={String(overview.total_houses)} />
              <SummaryCard label="Bookings" value={String(overview.total_bookings)} />
              <SummaryCard label="Support" value={String(overview.support_inbox)} />
              <SummaryCard label="Pending Landlords" value={String(overview.pending_landlords)} />
              <SummaryCard label="Pending Bookings" value={String(overview.pending_bookings)} />
            </View>

            <SectionCard title="Action queue">
              <View style={styles.itemCard}>
                <Text style={styles.itemTitle}>Pending landlords</Text>
                <Text style={styles.itemMeta}>{overview.pending_landlords} accounts are waiting for review.</Text>
              </View>
              <View style={styles.itemCard}>
                <Text style={styles.itemTitle}>Pending bookings</Text>
                <Text style={styles.itemMeta}>{overview.pending_bookings} booking requests may need intervention.</Text>
              </View>
            </SectionCard>

            <SectionCard title="Recent bookings">
              {overview.recent_bookings
                .filter((booking) => {
                  const target = `${booking.house_title} ${booking.tenant_name} ${booking.house_location}`.toLowerCase();
                  return query.trim() === '' || target.includes(query.trim().toLowerCase());
                })
                .map((booking) => (
                  <View key={booking.id} style={styles.itemCard}>
                    <Text style={styles.itemTitle}>{booking.house_title}</Text>
                    <Text style={styles.itemMeta}>{booking.tenant_name} - {booking.status}</Text>
                    <Text style={styles.itemMeta}>{booking.house_location}</Text>
                  </View>
                ))}
            </SectionCard>

            <SectionCard title="Latest users">
              {overview.recent_users
                .filter((item) => {
                  const target = `${item.name} ${item.email} ${item.user_type}`.toLowerCase();
                  return query.trim() === '' || target.includes(query.trim().toLowerCase());
                })
                .map((item) => (
                  <View key={item.id} style={styles.itemCard}>
                    <Text style={styles.itemTitle}>{item.name}</Text>
                    <Text style={styles.itemMeta}>{item.email}</Text>
                    <Text style={styles.itemMeta}>{item.user_type}</Text>
                  </View>
                ))}
            </SectionCard>

            <SectionCard title="Newest houses">
              {overview.recent_houses
                .filter((item) => {
                  const target = `${item.title} ${item.location} ${item.owner_name}`.toLowerCase();
                  return query.trim() === '' || target.includes(query.trim().toLowerCase());
                })
                .map((item) => (
                  <View key={item.id} style={styles.itemCard}>
                    <Text style={styles.itemTitle}>{item.title}</Text>
                    <Text style={styles.itemMeta}>{item.location}</Text>
                    <Text style={styles.itemMeta}>{item.owner_name} - {item.status_name}</Text>
                  </View>
                ))}
            </SectionCard>
          </>
        ) : null}

        {mode === 'users' ? (
          <>
            <View style={styles.summaryRow}>
              <SummaryCard label="All" value={String(users.length)} />
              <SummaryCard label="Tenants" value={String(userTotals.tenant ?? 0)} />
              <SummaryCard label="Landlords" value={String(userTotals.landlord ?? 0)} />
              <SummaryCard label="Admins" value={String(userTotals.admin ?? 0)} />
            </View>
            {filteredUsers.map((item) => (
              <Pressable key={item.id} style={styles.panelCard} onPress={() => setSelectedUser(item)}>
                <Text style={styles.itemTitle}>{item.name}</Text>
                <Text style={styles.itemMeta}>{item.email}</Text>
                <Text style={styles.itemMeta}>{item.phone || 'No phone'} - {item.user_type}</Text>
                <View style={styles.actionWrap}>
                  <SmallAction label="Tenant" onPress={() => updateRole(item.id, 'tenant')} />
                  <SmallAction label="Landlord" onPress={() => updateRole(item.id, 'landlord')} />
                  <SmallAction label="Admin" onPress={() => updateRole(item.id, 'admin')} />
                  {item.id !== user.id ? <SmallAction label="Delete" danger onPress={() => deleteUser(item.id)} /> : null}
                </View>
              </Pressable>
            ))}
            {filteredUsers.length === 0 ? (
              <View style={styles.centered}>
                <Text style={styles.emptyTitle}>No users match your search</Text>
                <Text style={styles.emptyText}>Try another search phrase or role filter.</Text>
              </View>
            ) : null}
          </>
        ) : null}

        {mode === 'bookings' ? (
          <>
            <View style={styles.summaryRow}>
              <SummaryCard label="Pending" value={String(bookingTotals.pending ?? 0)} />
              <SummaryCard label="Approved" value={String(bookingTotals.approved ?? 0)} />
              <SummaryCard label="Cancelled" value={String(bookingTotals.cancelled ?? 0)} />
              <SummaryCard label="Completed" value={String(bookingTotals.completed ?? 0)} />
            </View>
            {filteredBookings.map((booking) => {
              const targetLabel = booking.room_name ? `${booking.room_name} / ${booking.house_title}` : booking.house_title;
              return (
                <Pressable key={booking.id} style={styles.panelCard} onPress={() => setSelectedBooking(booking)}>
                  <Text style={styles.status}>{booking.status}</Text>
                  <Text style={styles.itemTitle}>{targetLabel}</Text>
                  <Text style={styles.itemMeta}>{booking.tenant_name}</Text>
                  <Text style={styles.itemMeta}>{booking.location}</Text>
                  <Text style={styles.itemMeta}>{booking.price.toLocaleString()} TZS</Text>
                  <View style={styles.actionWrap}>
                    {booking.status !== 'approved' ? <SmallAction label="Approve" onPress={() => actOnBooking(booking.id, 'approve')} /> : null}
                    {booking.status !== 'cancelled' ? <SmallAction label="Cancel" danger onPress={() => actOnBooking(booking.id, 'cancel')} /> : null}
                  </View>
                </Pressable>
              );
            })}
            {filteredBookings.length === 0 ? (
              <View style={styles.centered}>
                <Text style={styles.emptyTitle}>No bookings match your search</Text>
                <Text style={styles.emptyText}>Try another search phrase or booking filter.</Text>
              </View>
            ) : null}
          </>
        ) : null}
      </ScrollView>

      <Modal visible={selectedUser !== null} animationType="slide" onRequestClose={() => setSelectedUser(null)}>
        <View style={styles.modalShell}>
          <View style={styles.modalHeader}>
            <View style={{ flex: 1 }}>
              <Text style={styles.modalTitle}>{selectedUser?.name}</Text>
              <Text style={styles.modalMeta}>{selectedUser?.email}</Text>
            </View>
            <Pressable style={styles.secondaryAction} onPress={() => setSelectedUser(null)}>
              <Text style={styles.secondaryActionText}>Close</Text>
            </Pressable>
          </View>
          {selectedUser ? (
            <ScrollView contentContainerStyle={styles.modalContent}>
              <DetailRow label="Email" value={selectedUser.email} />
              <DetailRow label="Phone" value={selectedUser.phone || 'No phone'} />
              <DetailRow label="Role" value={selectedUser.user_type} />
              <DetailRow label="Created" value={new Date(selectedUser.created_at).toLocaleString()} />
              <View style={styles.actionWrap}>
                <SmallAction label="Tenant" onPress={() => updateRole(selectedUser.id, 'tenant')} />
                <SmallAction label="Landlord" onPress={() => updateRole(selectedUser.id, 'landlord')} />
                <SmallAction label="Admin" onPress={() => updateRole(selectedUser.id, 'admin')} />
                {selectedUser.id !== user.id ? <SmallAction label="Delete" danger onPress={() => deleteUser(selectedUser.id)} /> : null}
              </View>
            </ScrollView>
          ) : null}
        </View>
      </Modal>

      <Modal visible={selectedBooking !== null} animationType="slide" onRequestClose={() => setSelectedBooking(null)}>
        <View style={styles.modalShell}>
          <View style={styles.modalHeader}>
            <View style={{ flex: 1 }}>
              <Text style={styles.modalTitle}>{selectedBooking?.room_name ? `${selectedBooking.room_name} / ${selectedBooking.house_title}` : selectedBooking?.house_title}</Text>
              <Text style={styles.modalMeta}>{selectedBooking?.tenant_name}</Text>
            </View>
            <Pressable style={styles.secondaryAction} onPress={() => setSelectedBooking(null)}>
              <Text style={styles.secondaryActionText}>Close</Text>
            </Pressable>
          </View>
          {selectedBooking ? (
            <ScrollView contentContainerStyle={styles.modalContent}>
              <DetailRow label="Status" value={selectedBooking.status} />
              <DetailRow label="Tenant" value={selectedBooking.tenant_name} />
              <DetailRow label="Phone" value={selectedBooking.tenant_phone || 'No phone'} />
              <DetailRow label="Location" value={selectedBooking.location} />
              <DetailRow label="Amount" value={`${selectedBooking.price.toLocaleString()} TZS`} />
              <DetailRow label="Created" value={new Date(selectedBooking.created_at).toLocaleString()} />
              {selectedBooking.start_date ? <DetailRow label="Start date" value={selectedBooking.start_date} /> : null}
              {selectedBooking.end_date ? <DetailRow label="End date" value={selectedBooking.end_date} /> : null}
              <View style={styles.actionWrap}>
                {selectedBooking.status !== 'approved' ? <SmallAction label="Approve" onPress={() => actOnBooking(selectedBooking.id, 'approve')} /> : null}
                {selectedBooking.status !== 'cancelled' ? <SmallAction label="Cancel" danger onPress={() => actOnBooking(selectedBooking.id, 'cancel')} /> : null}
              </View>
            </ScrollView>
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

function SectionCard({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <View style={styles.sectionCard}>
      <Text style={styles.sectionTitle}>{title}</Text>
      {children}
    </View>
  );
}

function SmallAction({ label, onPress, danger }: { label: string; onPress: () => void; danger?: boolean }) {
  return (
    <Pressable style={[styles.smallAction, danger && styles.smallActionDanger]} onPress={onPress}>
      <Text style={[styles.smallActionText, danger && styles.smallActionTextDanger]}>{label}</Text>
    </Pressable>
  );
}

function DetailRow({ label, value }: { label: string; value: string }) {
  return (
    <View style={styles.detailRow}>
      <Text style={styles.detailLabel}>{label}</Text>
      <Text style={styles.detailValue}>{value}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  centered: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24 },
  content: { padding: 18, gap: 16 },
  header: { marginBottom: 4 },
  kicker: { color: '#f58a07', fontWeight: '800', textTransform: 'uppercase', letterSpacing: 1.1, fontSize: 12 },
  title: { marginTop: 6, color: '#164d5c', fontSize: 24, fontWeight: '800' },
  error: { marginTop: 10, color: '#a12f2f', fontWeight: '700' },
  modeRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  modeChip: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  modeChipActive: { backgroundColor: '#0f6174' },
  modeChipText: { color: '#164d5c', fontWeight: '700', textTransform: 'capitalize' },
  modeChipTextActive: { color: '#fff' },
  searchInput: {
    minHeight: 52,
    borderRadius: 16,
    backgroundColor: '#fffdfb',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.18)',
    paddingHorizontal: 14,
    paddingVertical: 12,
    color: '#164d5c',
  },
  filterRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  filterChip: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  filterChipActive: { backgroundColor: '#0f6174' },
  filterChipText: { color: '#164d5c', fontWeight: '700', textTransform: 'capitalize' },
  filterChipTextActive: { color: '#fff' },
  summaryRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  summaryCard: { width: '47%', borderRadius: 20, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 16 },
  summaryValue: { color: '#164d5c', fontSize: 28, fontWeight: '800' },
  summaryLabel: { color: '#5f7077', marginTop: 6, fontWeight: '700' },
  sectionCard: { borderRadius: 24, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 18, gap: 10 },
  sectionTitle: { color: '#164d5c', fontSize: 20, fontWeight: '800', marginBottom: 10 },
  panelCard: { borderRadius: 24, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 18 },
  itemCard: { marginTop: 10, borderRadius: 18, backgroundColor: '#f7f2eb', padding: 14 },
  itemTitle: { color: '#164d5c', fontSize: 18, fontWeight: '800' },
  itemMeta: { marginTop: 6, color: '#5f7077' },
  actionWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 },
  smallAction: { minHeight: 42, borderRadius: 14, backgroundColor: '#eef5f6', paddingHorizontal: 14, alignItems: 'center', justifyContent: 'center' },
  smallActionDanger: { backgroundColor: '#fdeceb' },
  smallActionText: { color: '#164d5c', fontWeight: '800' },
  smallActionTextDanger: { color: '#a12f2f' },
  status: { alignSelf: 'flex-start', backgroundColor: 'rgba(245,138,7,0.14)', color: '#9a5a04', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 7, fontWeight: '800', fontSize: 12, textTransform: 'uppercase' },
  emptyTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800', textAlign: 'center' },
  emptyText: { color: '#5f7077', marginTop: 10, textAlign: 'center', lineHeight: 22 },
  modalShell: { flex: 1, backgroundColor: '#f4efe7' },
  modalHeader: { padding: 18, flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: 'rgba(255,250,246,0.96)' },
  modalTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800' },
  modalMeta: { marginTop: 8, color: '#5f7077' },
  modalContent: { padding: 18, gap: 12, paddingBottom: 30 },
  detailRow: { borderRadius: 18, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 14 },
  detailLabel: { color: '#5f7077', fontWeight: '700', textTransform: 'uppercase', fontSize: 11, letterSpacing: 1 },
  detailValue: { marginTop: 6, color: '#164d5c', fontSize: 17, fontWeight: '700' },
  secondaryAction: { minHeight: 44, borderRadius: 14, backgroundColor: '#f2ece3', paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
  secondaryActionText: { color: '#164d5c', fontWeight: '800' },
});
