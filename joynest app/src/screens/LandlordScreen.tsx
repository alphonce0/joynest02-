import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Image, Modal, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiClient } from '../services/api';
import { LandlordBooking, LandlordHouse, ServiceRequest, User } from '../types';

type WorkspaceMode = 'overview' | 'houses' | 'bookings' | 'requests';
type BookingFilter = 'all' | 'pending' | 'approved' | 'active' | 'issue';
type RequestRow = { kind: 'request'; booking: LandlordBooking; request: ServiceRequest };
type HouseRow = { kind: 'house'; house: LandlordHouse };
type BookingRow = { kind: 'booking'; booking: LandlordBooking };
type WorkspaceRow = HouseRow | BookingRow | RequestRow;

export function LandlordScreen({ api, user }: { api: ApiClient; user: User }) {
  const [houses, setHouses] = useState<LandlordHouse[]>([]);
  const [bookings, setBookings] = useState<LandlordBooking[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [selectedRequest, setSelectedRequest] = useState<{ bookingId: number; request: ServiceRequest } | null>(null);
  const [selectedBooking, setSelectedBooking] = useState<LandlordBooking | null>(null);
  const [requestStatus, setRequestStatus] = useState<'in_progress' | 'resolved' | 'closed'>('in_progress');
  const [responseText, setResponseText] = useState('');
  const [submittingRequest, setSubmittingRequest] = useState(false);
  const [mode, setMode] = useState<WorkspaceMode>('overview');
  const [query, setQuery] = useState('');
  const [bookingFilter, setBookingFilter] = useState<BookingFilter>('all');

  const loadLandlordData = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }

      const [nextHouses, nextBookings] = await Promise.all([
        api.myLandlordHouses(),
        api.myLandlordBookings(),
      ]);

      setHouses(nextHouses);
      setBookings(nextBookings);
      if (selectedBooking) {
        const refreshed = nextBookings.find((booking) => booking.booking_id === selectedBooking.booking_id) ?? null;
        setSelectedBooking(refreshed);
      }
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load landlord data.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  useEffect(() => {
    if (user.user_type === 'landlord') {
      loadLandlordData();
    } else {
      setLoading(false);
    }
  }, []);

  const actOnBooking = async (bookingId: number, action: 'approve' | 'cancel') => {
    try {
      setError(null);
      await api.landlordBookingAction({ booking_id: bookingId, action });
      await loadLandlordData(true);
    } catch (actionError) {
      setError(actionError instanceof Error ? actionError.message : 'Unable to update booking.');
    }
  };

  const openRequestModal = (bookingId: number, request: ServiceRequest) => {
    setSelectedRequest({ bookingId, request });
    setRequestStatus(
      request.status === 'resolved' || request.status === 'closed' || request.status === 'in_progress'
        ? request.status
        : 'in_progress'
    );
    setResponseText(request.landlord_response || '');
  };

  const closeRequestModal = () => {
    setSelectedRequest(null);
    setRequestStatus('in_progress');
    setResponseText('');
  };

  const submitRequestResponse = async () => {
    if (!selectedRequest || responseText.trim() === '') {
      setError('Please write a response for the tenant request.');
      return;
    }

    try {
      setSubmittingRequest(true);
      setError(null);
      await api.respondServiceRequest({
        booking_id: selectedRequest.bookingId,
        request_id: selectedRequest.request.id,
        request_status: requestStatus,
        landlord_response: responseText.trim(),
      });
      closeRequestModal();
      await loadLandlordData(true);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : 'Unable to update tenant request.');
    } finally {
      setSubmittingRequest(false);
    }
  };

  const filteredHouses = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    return houses.filter((house) => (
      normalizedQuery === '' ||
      house.title.toLowerCase().includes(normalizedQuery) ||
      house.location.toLowerCase().includes(normalizedQuery) ||
      house.status_name.toLowerCase().includes(normalizedQuery)
    ));
  }, [houses, query]);

  const filteredBookings = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    return bookings.filter((booking) => {
      const hasIssue = booking.service_requests.some((request) => request.status !== 'resolved' && request.status !== 'closed');
      const contractActive = booking.contract_signed && (!booking.contract_status || booking.contract_status === 'active' || booking.contract_status === 'not_signed');
      const matchesQuery =
        normalizedQuery === '' ||
        booking.tenant_name.toLowerCase().includes(normalizedQuery) ||
        booking.house_title.toLowerCase().includes(normalizedQuery) ||
        (booking.room_name || '').toLowerCase().includes(normalizedQuery) ||
        booking.house_location.toLowerCase().includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      switch (bookingFilter) {
        case 'pending':
          return booking.booking_status === 'pending';
        case 'approved':
          return booking.booking_status === 'approved';
        case 'active':
          return contractActive;
        case 'issue':
          return hasIssue;
        default:
          return true;
      }
    });
  }, [bookings, bookingFilter, query]);

  const requestRows = useMemo(() => (
    filteredBookings.flatMap((booking) =>
      booking.service_requests
        .filter((request) => request.status !== 'resolved' && request.status !== 'closed')
        .map((request) => ({ kind: 'request' as const, booking, request }))
    )
  ), [filteredBookings]);

  if (user.user_type !== 'landlord') {
    return (
      <View style={styles.centered}>
        <Text style={styles.emptyTitle}>Landlord section</Text>
        <Text style={styles.emptyText}>This tab is for landlord account management.</Text>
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

  const pending = houses.reduce((sum, house) => sum + house.pending_bookings, 0);
  const tenants = houses.reduce((sum, house) => sum + house.total_tenants, 0);
  const rows: WorkspaceRow[] =
    mode === 'houses'
      ? filteredHouses.map((house) => ({ kind: 'house' as const, house }))
      : mode === 'bookings'
        ? filteredBookings.map((booking) => ({ kind: 'booking' as const, booking }))
        : mode === 'requests'
          ? requestRows
          : [];

  return (
    <>
      <FlatList
        data={rows}
        keyExtractor={(item, index) => {
          if (item.kind === 'house') {
            return `house-${item.house.id}`;
          }
          if (item.kind === 'booking') {
            return `booking-${item.booking.booking_id}`;
          }
          return `request-${item.booking.booking_id}-${item.request.id}-${index}`;
        }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadLandlordData(true)} />}
        contentContainerStyle={styles.listContent}
        ListHeaderComponent={
          <View style={styles.headerBlock}>
            <Text style={styles.kicker}>Landlord center</Text>
            <Text style={styles.title}>Manage listings, bookings, and tenant requests</Text>
            <View style={styles.summaryWrap}>
              <SummaryCard label="Houses" value={String(houses.length)} />
              <SummaryCard label="Bookings" value={String(bookings.length)} />
              <SummaryCard label="Pending" value={String(pending)} />
              <SummaryCard label="Tenants" value={String(tenants)} />
            </View>
            <View style={styles.modeRow}>
              {([
                ['overview', 'Overview'],
                ['houses', 'Houses'],
                ['bookings', 'Bookings'],
                ['requests', 'Requests'],
              ] as const).map(([value, label]) => (
                <Pressable key={value} style={[styles.modeChip, mode === value && styles.modeChipActive]} onPress={() => setMode(value)}>
                  <Text style={[styles.modeChipText, mode === value && styles.modeChipTextActive]}>{label}</Text>
                </Pressable>
              ))}
            </View>
            <TextInput
              style={styles.searchInput}
              value={query}
              onChangeText={setQuery}
              placeholder={mode === 'houses' ? 'Search houses by title or location' : 'Search bookings by tenant, house, or room'}
              placeholderTextColor="#8a979c"
            />
            {mode !== 'houses' ? (
              <View style={styles.filterRow}>
                {([
                  ['all', 'All'],
                  ['pending', 'Pending'],
                  ['approved', 'Approved'],
                  ['active', 'Active'],
                  ['issue', 'Needs Attention'],
                ] as const).map(([value, label]) => (
                  <Pressable key={value} style={[styles.filterChip, bookingFilter === value && styles.filterChipActive]} onPress={() => setBookingFilter(value)}>
                    <Text style={[styles.filterChipText, bookingFilter === value && styles.filterChipTextActive]}>{label}</Text>
                  </Pressable>
                ))}
              </View>
            ) : null}
            {error ? <Text style={styles.error}>{error}</Text> : null}
            {mode === 'overview' ? (
              <View style={styles.overviewStack}>
                <SectionCard title="Priority requests">
                  {requestRows.slice(0, 3).map(({ booking, request }) => (
                    <View key={`priority-${booking.booking_id}-${request.id}`} style={styles.inlineCard}>
                      <Text style={styles.requestTitle}>{request.subject}</Text>
                      <Text style={styles.meta}>{booking.tenant_name} - {booking.house_title}</Text>
                      <Pressable style={styles.inlineAction} onPress={() => openRequestModal(booking.booking_id, request)}>
                        <Text style={styles.inlineActionText}>Respond</Text>
                      </Pressable>
                    </View>
                  ))}
                  {requestRows.length === 0 ? <Text style={styles.emptyText}>No open service requests right now.</Text> : null}
                </SectionCard>
                <SectionCard title="Pending approvals">
                  {filteredBookings.filter((booking) => booking.booking_status === 'pending').slice(0, 3).map((booking) => (
                    <View key={`pending-${booking.booking_id}`} style={styles.inlineCard}>
                      <Text style={styles.requestTitle}>{booking.room_name ? `${booking.room_name} / ${booking.house_title}` : booking.house_title}</Text>
                      <Text style={styles.meta}>{booking.tenant_name} - {booking.house_location}</Text>
                      <View style={styles.actionRow}>
                        <Pressable style={styles.primaryAction} onPress={() => actOnBooking(booking.booking_id, 'approve')}>
                          <Text style={styles.primaryActionText}>Approve</Text>
                        </Pressable>
                        <Pressable style={styles.secondaryAction} onPress={() => actOnBooking(booking.booking_id, 'cancel')}>
                          <Text style={styles.secondaryActionText}>Cancel</Text>
                        </Pressable>
                      </View>
                    </View>
                  ))}
                  {filteredBookings.filter((booking) => booking.booking_status === 'pending').length === 0 ? (
                    <Text style={styles.emptyText}>No pending booking approvals.</Text>
                  ) : null}
                </SectionCard>
              </View>
            ) : null}
          </View>
        }
        renderItem={({ item }) => {
          if (item.kind === 'house') {
            const house = item.house;
            const isRoomRental = house.rental_type === 'room';
            return (
              <View style={styles.card}>
                <Image source={{ uri: house.image_url || 'https://via.placeholder.com/800x500?text=JoyNest+House' }} style={styles.image} resizeMode="cover" />
                <View style={styles.cardBody}>
                  <Text style={styles.status}>{house.status_name}</Text>
                  <Text style={styles.cardTitle}>{house.title}</Text>
                  <Text style={styles.meta}>{house.location}</Text>
                  <Text style={styles.meta}>{house.price.toLocaleString()} TZS - {house.duration_type || 'monthly'}</Text>
                  <Text style={styles.meta}>{isRoomRental ? `${house.available_room_count}/${house.room_count} rooms left` : 'Whole house listing'}</Text>
                  <Text style={styles.meta}>Bookings: {house.total_bookings} - Pending: {house.pending_bookings} - Tenants: {house.total_tenants}</Text>
                </View>
              </View>
            );
          }

          if (item.kind === 'request') {
            const row = item;
            return (
              <View style={styles.requestPanel}>
                <Text style={styles.requestTitle}>{row.request.subject}</Text>
                <Text style={styles.meta}>{row.booking.tenant_name} - {row.booking.house_title}</Text>
                <Text style={styles.meta}>{row.request.request_type} - {row.request.status}</Text>
                <Text style={styles.meta}>{row.request.message}</Text>
                <Pressable style={styles.inlineAction} onPress={() => openRequestModal(row.booking.booking_id, row.request)}>
                  <Text style={styles.inlineActionText}>{row.request.landlord_response ? 'Update Response' : 'Respond'}</Text>
                </Pressable>
              </View>
            );
          }

          const booking = item.booking;
          const targetLabel = booking.room_name ? `${booking.room_name} / ${booking.house_title}` : booking.house_title;
          const contractStatus = booking.contract_signed
            ? booking.contract_status && booking.contract_status !== 'not_signed'
              ? booking.contract_status
              : 'active'
            : 'not signed';
          const hasIssue = booking.service_requests.some((request) => request.status !== 'resolved' && request.status !== 'closed');

          return (
            <Pressable style={styles.bookingCard} onPress={() => setSelectedBooking(booking)}>
              <Text style={styles.bookingStatus}>{booking.booking_status.toUpperCase()}</Text>
              <Text style={styles.cardTitle}>{targetLabel}</Text>
              <Text style={styles.meta}>Tenant: {booking.tenant_name}</Text>
              <Text style={styles.meta}>Email: {booking.tenant_email}</Text>
              <Text style={styles.meta}>Phone: {booking.tenant_phone || 'Not provided'}</Text>
              <Text style={styles.meta}>Contract: {contractStatus}</Text>
              {booking.start_date || booking.end_date ? <Text style={styles.meta}>Period: {booking.start_date || 'Not set'} to {booking.end_date || 'Not set'}</Text> : null}
              {hasIssue ? <Text style={styles.warningText}>This booking has open tenant requests.</Text> : null}
              {booking.booking_status === 'pending' ? (
                <View style={styles.actionRow}>
                  <Pressable style={styles.primaryAction} onPress={() => actOnBooking(booking.booking_id, 'approve')}>
                    <Text style={styles.primaryActionText}>Approve</Text>
                  </Pressable>
                  <Pressable style={styles.secondaryAction} onPress={() => actOnBooking(booking.booking_id, 'cancel')}>
                    <Text style={styles.secondaryActionText}>Cancel</Text>
                  </Pressable>
                </View>
              ) : null}
            </Pressable>
          );
        }}
        ListEmptyComponent={
          <View style={styles.centered}>
            <Text style={styles.emptyTitle}>
              {mode === 'houses' ? 'No houses match your search' : mode === 'requests' ? 'No open requests' : 'No bookings match your search'}
            </Text>
            <Text style={styles.emptyText}>Try another search phrase or filter.</Text>
          </View>
        }
      />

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
            <FlatList
              data={selectedBooking.service_requests}
              keyExtractor={(item) => String(item.id)}
              contentContainerStyle={styles.detailContent}
              ListHeaderComponent={
                <View style={styles.detailTop}>
                  {selectedBooking.image_url ? <Image source={{ uri: selectedBooking.image_url }} style={styles.detailImage} resizeMode="cover" /> : null}
                  <DetailRow label="Tenant" value={selectedBooking.tenant_name} />
                  <DetailRow label="Email" value={selectedBooking.tenant_email} />
                  <DetailRow label="Phone" value={selectedBooking.tenant_phone || 'Not provided'} />
                  <DetailRow label="Location" value={selectedBooking.house_location} />
                  <DetailRow label="Booking status" value={selectedBooking.booking_status} />
                  <DetailRow label="Contract" value={selectedBooking.contract_signed ? (selectedBooking.contract_status || 'active') : 'not signed'} />
                  {selectedBooking.start_date ? <DetailRow label="Start" value={selectedBooking.start_date} /> : null}
                  {selectedBooking.end_date ? <DetailRow label="End" value={selectedBooking.end_date} /> : null}
                  {selectedBooking.tenant_notes ? <DetailRow label="Tenant notes" value={selectedBooking.tenant_notes} /> : null}
                  {selectedBooking.booking_status === 'pending' ? (
                    <View style={styles.actionRow}>
                      <Pressable style={styles.primaryAction} onPress={() => actOnBooking(selectedBooking.booking_id, 'approve')}>
                        <Text style={styles.primaryActionText}>Approve</Text>
                      </Pressable>
                      <Pressable style={styles.secondaryAction} onPress={() => actOnBooking(selectedBooking.booking_id, 'cancel')}>
                        <Text style={styles.secondaryActionText}>Cancel</Text>
                      </Pressable>
                    </View>
                  ) : null}
                  <Text style={styles.sectionTitle}>Tenant requests</Text>
                </View>
              }
              renderItem={({ item }) => (
                <View style={styles.requestPanel}>
                  <Text style={styles.requestTitle}>{item.subject}</Text>
                  <Text style={styles.meta}>{item.request_type} - {item.status}</Text>
                  <Text style={styles.meta}>{item.message}</Text>
                  {item.landlord_response ? <Text style={styles.responseText}>Response: {item.landlord_response}</Text> : null}
                  <Pressable style={styles.inlineAction} onPress={() => openRequestModal(selectedBooking.booking_id, item)}>
                    <Text style={styles.inlineActionText}>{item.landlord_response ? 'Update Response' : 'Respond'}</Text>
                  </Pressable>
                </View>
              )}
              ListEmptyComponent={
                <View style={styles.inlineCard}>
                  <Text style={styles.emptyText}>No tenant requests have been created for this booking.</Text>
                </View>
              }
            />
          ) : null}
        </View>
      </Modal>

      <Modal visible={selectedRequest !== null} animationType="slide" transparent onRequestClose={closeRequestModal}>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <Text style={styles.modalTitle}>Respond to Tenant Request</Text>
            <Text style={styles.modalMeta}>{selectedRequest?.request.subject}</Text>
            <Text style={styles.modalLabel}>Status</Text>
            <View style={styles.typeRow}>
              {(['in_progress', 'resolved', 'closed'] as const).map((status) => (
                <Pressable key={status} style={[styles.typeChip, requestStatus === status && styles.typeChipActive]} onPress={() => setRequestStatus(status)}>
                  <Text style={[styles.typeChipText, requestStatus === status && styles.typeChipTextActive]}>{status.replace('_', ' ')}</Text>
                </Pressable>
              ))}
            </View>
            <Text style={styles.modalLabel}>Response</Text>
            <TextInput
              style={[styles.input, styles.textArea]}
              value={responseText}
              onChangeText={setResponseText}
              placeholder="Tell the tenant what was done or what happens next..."
              multiline
            />
            <View style={styles.modalActions}>
              <Pressable style={styles.secondaryAction} onPress={closeRequestModal}>
                <Text style={styles.secondaryActionText}>Close</Text>
              </Pressable>
              <Pressable style={styles.primaryAction} onPress={submitRequestResponse} disabled={submittingRequest}>
                <Text style={styles.primaryActionText}>{submittingRequest ? 'Saving...' : 'Save Response'}</Text>
              </Pressable>
            </View>
          </View>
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
  listContent: { padding: 18, gap: 14 },
  headerBlock: { gap: 14 },
  kicker: { color: '#f58a07', fontWeight: '800', textTransform: 'uppercase', letterSpacing: 1.1, fontSize: 12 },
  title: { color: '#164d5c', fontSize: 24, fontWeight: '800' },
  summaryWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  summaryCard: { width: '47%', borderRadius: 20, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 16 },
  summaryValue: { color: '#164d5c', fontSize: 28, fontWeight: '800' },
  summaryLabel: { color: '#5f7077', marginTop: 6, fontWeight: '700' },
  modeRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  modeChip: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  modeChipActive: { backgroundColor: '#0f6174' },
  modeChipText: { color: '#164d5c', fontWeight: '700' },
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
  filterRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  filterChip: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  filterChipActive: { backgroundColor: '#0f6174' },
  filterChipText: { color: '#164d5c', fontWeight: '700' },
  filterChipTextActive: { color: '#fff' },
  overviewStack: { gap: 14 },
  sectionCard: { borderRadius: 24, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 18, gap: 10 },
  sectionTitle: { color: '#164d5c', fontSize: 20, fontWeight: '800' },
  error: { color: '#a12f2f', fontWeight: '700' },
  card: { overflow: 'hidden', borderRadius: 24, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)' },
  bookingCard: { borderRadius: 24, backgroundColor: '#f7f2eb', borderWidth: 1, borderColor: 'rgba(15,97,116,0.1)', padding: 18 },
  inlineCard: { borderRadius: 18, backgroundColor: '#f7f2eb', padding: 14 },
  image: { width: '100%', height: 180, backgroundColor: '#efe6da' },
  cardBody: { padding: 16 },
  status: { alignSelf: 'flex-start', backgroundColor: 'rgba(15,97,116,0.1)', color: '#0f6174', fontWeight: '800', fontSize: 12, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 7 },
  bookingStatus: { alignSelf: 'flex-start', backgroundColor: 'rgba(245,138,7,0.14)', color: '#9a5a04', fontWeight: '800', fontSize: 12, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 7 },
  cardTitle: { marginTop: 12, color: '#164d5c', fontSize: 20, fontWeight: '800' },
  meta: { marginTop: 8, color: '#5f7077', lineHeight: 20 },
  warningText: { marginTop: 10, color: '#9a5a04', fontWeight: '700' },
  actionRow: { flexDirection: 'row', gap: 10, marginTop: 14, flexWrap: 'wrap' },
  primaryAction: { minHeight: 44, borderRadius: 14, backgroundColor: '#0f6174', paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
  primaryActionText: { color: '#fff', fontWeight: '800' },
  secondaryAction: { minHeight: 44, borderRadius: 14, backgroundColor: '#f2ece3', paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
  secondaryActionText: { color: '#164d5c', fontWeight: '800' },
  requestPanel: { borderRadius: 18, backgroundColor: '#eef5f6', padding: 14 },
  requestTitle: { color: '#164d5c', fontWeight: '700' },
  inlineAction: { marginTop: 10, alignSelf: 'flex-start', minHeight: 40, borderRadius: 12, backgroundColor: '#0f6174', paddingHorizontal: 14, alignItems: 'center', justifyContent: 'center' },
  inlineActionText: { color: '#fff', fontWeight: '800' },
  modalShell: { flex: 1, backgroundColor: '#f4efe7' },
  modalHeader: { padding: 18, flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: 'rgba(255,250,246,0.96)' },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(9,12,16,0.42)', justifyContent: 'center', padding: 18 },
  modalCard: { borderRadius: 24, backgroundColor: '#fffaf6', padding: 18 },
  modalTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800' },
  modalMeta: { marginTop: 8, color: '#5f7077' },
  modalLabel: { marginTop: 14, color: '#5f7077', fontWeight: '700' },
  typeRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap', marginTop: 10 },
  typeChip: { paddingHorizontal: 12, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  typeChipActive: { backgroundColor: '#0f6174' },
  typeChipText: { color: '#164d5c', fontWeight: '700' },
  typeChipTextActive: { color: '#fff' },
  input: { marginTop: 8, minHeight: 50, borderRadius: 16, backgroundColor: '#fff', borderWidth: 1, borderColor: 'rgba(15,97,116,0.14)', paddingHorizontal: 14, paddingVertical: 12, color: '#164d5c' },
  textArea: { minHeight: 110, textAlignVertical: 'top' },
  modalActions: { marginTop: 18, flexDirection: 'row', justifyContent: 'flex-end', gap: 10 },
  detailContent: { padding: 18, gap: 12, paddingBottom: 30 },
  detailTop: { gap: 12 },
  detailImage: { width: '100%', height: 220, borderRadius: 22, backgroundColor: '#efe6da' },
  detailRow: { borderRadius: 18, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 14 },
  detailLabel: { color: '#5f7077', fontWeight: '700', textTransform: 'uppercase', fontSize: 11, letterSpacing: 1 },
  detailValue: { marginTop: 6, color: '#164d5c', fontSize: 17, fontWeight: '700' },
  responseText: { marginTop: 8, color: '#0f6174', fontWeight: '600', lineHeight: 20 },
  emptyTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800', textAlign: 'center' },
  emptyText: { color: '#5f7077', marginTop: 10, textAlign: 'center', lineHeight: 22 },
});
