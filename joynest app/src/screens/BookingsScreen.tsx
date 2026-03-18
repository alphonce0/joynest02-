import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Image, Modal, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiClient } from '../services/api';
import { Booking, User } from '../types';

type BookingFilter = 'all' | 'pending' | 'approved' | 'active' | 'issue';

export function BookingsScreen({ api, user }: { api: ApiClient; user: User }) {
  const [bookings, setBookings] = useState<Booking[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [selectedBookingId, setSelectedBookingId] = useState<number | null>(null);
  const [selectedBooking, setSelectedBooking] = useState<Booking | null>(null);
  const [requestType, setRequestType] = useState<'service' | 'problem' | 'other'>('service');
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState<BookingFilter>('all');
  const [landlordMessage, setLandlordMessage] = useState('');
  const [sendingMessage, setSendingMessage] = useState(false);

  const loadBookings = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
      const nextBookings = await api.myBookings();
      setBookings(nextBookings);
      if (selectedBooking) {
        const refreshedSelection = nextBookings.find((item) => item.id === selectedBooking.id) ?? null;
        setSelectedBooking(refreshedSelection);
      }
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load bookings.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  useEffect(() => {
    if (user.user_type === 'tenant') {
      loadBookings();
    } else {
      setLoading(false);
    }
  }, []);

  const filteredBookings = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();

    return bookings.filter((item) => {
      const target = item.room_name ? `${item.room_name} ${item.title}` : item.title;
      const matchesQuery =
        normalizedQuery === '' ||
        target.toLowerCase().includes(normalizedQuery) ||
        item.location.toLowerCase().includes(normalizedQuery) ||
        item.status.toLowerCase().includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      const contractIsActive = item.contract_signed && (!item.contract_status || item.contract_status === 'not_signed' || item.contract_status === 'active');
      const hasIssue = item.service_requests.some((request) => request.status !== 'resolved' && request.status !== 'closed');

      switch (filter) {
        case 'pending':
          return item.status === 'pending';
        case 'approved':
          return item.status === 'approved';
        case 'active':
          return contractIsActive;
        case 'issue':
          return hasIssue;
        default:
          return true;
      }
    });
  }, [bookings, filter, query]);

  const openBooking = (booking: Booking) => {
    setSelectedBooking(booking);
    setLandlordMessage('');
    setError(null);
  };

  const closeBooking = () => {
    setSelectedBooking(null);
    setLandlordMessage('');
  };

  const openRequestModal = (booking: Booking) => {
    setSelectedBooking(booking);
    setSelectedBookingId(booking.id);
    setRequestType('service');
    setSubject('');
    setMessage('');
    setError(null);
  };

  const closeRequestModal = () => {
    setSelectedBookingId(null);
    setRequestType('service');
    setSubject('');
    setMessage('');
  };

  const submitRequest = async () => {
    if (!selectedBookingId || subject.trim() === '' || message.trim() === '') {
      setError('Please complete the request form.');
      return;
    }

    try {
      setSubmitting(true);
      setError(null);
      await api.createServiceRequest({
        booking_id: selectedBookingId,
        request_type: requestType,
        subject: subject.trim(),
        message: message.trim(),
      });
      closeRequestModal();
      await loadBookings(true);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : 'Unable to send request.');
    } finally {
      setSubmitting(false);
    }
  };

  const sendLandlordMessage = async () => {
    if (!selectedBooking || landlordMessage.trim() === '') {
      setError('Write a message before contacting the landlord.');
      return;
    }

    try {
      setSendingMessage(true);
      setError(null);
      await api.sendMessage({
        house_id: selectedBooking.house_id,
        user_id: selectedBooking.owner_id,
        message: landlordMessage.trim(),
      });
      setLandlordMessage('');
    } catch (messageError) {
      setError(messageError instanceof Error ? messageError.message : 'Unable to contact the landlord.');
    } finally {
      setSendingMessage(false);
    }
  };

  if (user.user_type !== 'tenant') {
    return (
      <View style={styles.centered}>
        <Text style={styles.infoTitle}>Tenant bookings screen</Text>
        <Text style={styles.infoText}>This mobile area is currently focused on tenant bookings.</Text>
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
      <FlatList
        data={filteredBookings}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadBookings(true)} />}
        ListHeaderComponent={
          <View style={styles.header}>
            <Text style={styles.kicker}>Tenant center</Text>
            <Text style={styles.title}>Your bookings from the live backend</Text>
            <TextInput
              style={styles.searchInput}
              value={query}
              onChangeText={setQuery}
              placeholder="Search by house, room, or location"
              placeholderTextColor="#8a979c"
            />
            <View style={styles.filterRow}>
              {([
                ['all', 'All'],
                ['pending', 'Pending'],
                ['approved', 'Approved'],
                ['active', 'Active'],
                ['issue', 'Needs Attention'],
              ] as const).map(([value, label]) => (
                <Pressable key={value} style={[styles.filterChip, filter === value && styles.filterChipActive]} onPress={() => setFilter(value)}>
                  <Text style={[styles.filterChipText, filter === value && styles.filterChipTextActive]}>{label}</Text>
                </Pressable>
              ))}
            </View>
            {error ? <Text style={styles.error}>{error}</Text> : null}
          </View>
        }
        contentContainerStyle={styles.listContent}
        renderItem={({ item }) => {
          const target = item.room_name ? `${item.room_name} / ${item.title}` : item.title;
          const displayContractStatus = item.contract_signed && (!item.contract_status || item.contract_status === 'not_signed')
            ? 'active'
            : item.contract_status || 'not signed';
          const hasOpenIssue = item.service_requests.some((request) => request.status !== 'resolved' && request.status !== 'closed');

          return (
            <Pressable style={styles.card} onPress={() => openBooking(item)}>
              {item.image_url ? <Image source={{ uri: item.image_url }} style={styles.image} resizeMode="cover" /> : null}
              <Text style={styles.status}>{item.status.toUpperCase()}</Text>
              <Text style={styles.cardTitle}>{target}</Text>
              <Text style={styles.meta}>{item.location}</Text>
              <Text style={styles.meta}>Amount: {item.price.toLocaleString()} TZS</Text>
              <Text style={styles.meta}>Requested: {new Date(item.created_at).toLocaleDateString()}</Text>
              {item.contract_signed ? (
                <View style={styles.contractBox}>
                  <Text style={styles.contractTitle}>Contract Active</Text>
                  <Text style={styles.contractText}>Status: {displayContractStatus}</Text>
                  {item.start_date ? <Text style={styles.contractText}>Start: {item.start_date}</Text> : null}
                  {item.end_date ? <Text style={styles.contractText}>End: {item.end_date}</Text> : null}
                </View>
              ) : null}
              {hasOpenIssue ? <Text style={styles.warningText}>This booking has an open issue that still needs attention.</Text> : null}
              <View style={styles.actionRow}>
                <Pressable style={styles.secondaryButton} onPress={() => openBooking(item)}>
                  <Text style={styles.secondaryButtonText}>View Details</Text>
                </Pressable>
                {item.contract_signed && displayContractStatus === 'active' ? (
                  <Pressable style={styles.actionButton} onPress={() => openRequestModal(item)}>
                    <Text style={styles.actionButtonText}>Request Service</Text>
                  </Pressable>
                ) : null}
              </View>
            </Pressable>
          );
        }}
        ListEmptyComponent={
          <View style={styles.centered}>
            <Text style={styles.infoTitle}>{bookings.length ? 'No bookings match your search' : 'No bookings yet'}</Text>
            <Text style={styles.infoText}>
              {bookings.length ? 'Try another filter or search phrase.' : 'Once you request a house or room, it will appear here.'}
            </Text>
          </View>
        }
      />

      <Modal visible={selectedBooking !== null} animationType="slide" onRequestClose={closeBooking}>
        <View style={styles.modalShell}>
          <View style={styles.modalHeader}>
            <View style={{ flex: 1 }}>
              <Text style={styles.modalTitle}>{selectedBooking?.room_name ? `${selectedBooking.room_name} / ${selectedBooking.title}` : selectedBooking?.title}</Text>
              <Text style={styles.modalMeta}>{selectedBooking?.location}</Text>
            </View>
            <Pressable style={styles.closeButton} onPress={closeBooking}>
              <Text style={styles.closeButtonText}>Close</Text>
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
                  <DetailRow label="Booking status" value={selectedBooking.status} />
                  <DetailRow label="Requested" value={new Date(selectedBooking.created_at).toLocaleString()} />
                  <DetailRow label="Amount" value={`${selectedBooking.price.toLocaleString()} TZS`} />
                  <DetailRow label="Contract" value={selectedBooking.contract_signed ? (selectedBooking.contract_status || 'active') : 'not signed'} />
                  {selectedBooking.start_date ? <DetailRow label="Start date" value={selectedBooking.start_date} /> : null}
                  {selectedBooking.end_date ? <DetailRow label="End date" value={selectedBooking.end_date} /> : null}
                  {selectedBooking.tenant_notes ? <DetailRow label="Notes" value={selectedBooking.tenant_notes} /> : null}
                  {selectedBooking.contract_termination_reason ? (
                    <View style={styles.alertBox}>
                      <Text style={styles.alertTitle}>Contract update</Text>
                      <Text style={styles.alertText}>{selectedBooking.contract_termination_reason}</Text>
                    </View>
                  ) : null}
                  <View style={styles.messageCard}>
                    <Text style={styles.sectionTitle}>Contact landlord</Text>
                    <TextInput
                      style={styles.messageInput}
                      value={landlordMessage}
                      onChangeText={setLandlordMessage}
                      placeholder="Ask a follow-up about move-in, repairs, or billing"
                      placeholderTextColor="#8a979c"
                      multiline
                    />
                    <Pressable style={styles.secondaryButton} onPress={sendLandlordMessage} disabled={sendingMessage}>
                      <Text style={styles.secondaryButtonText}>{sendingMessage ? 'Sending...' : 'Send Message'}</Text>
                    </Pressable>
                  </View>
                  {selectedBooking.contract_signed ? (
                    <Pressable style={styles.actionButton} onPress={() => openRequestModal(selectedBooking)}>
                      <Text style={styles.actionButtonText}>Create Service Request</Text>
                    </Pressable>
                  ) : null}
                  <Text style={styles.sectionTitle}>Request history</Text>
                </View>
              }
              renderItem={({ item }) => (
                <View style={styles.requestCard}>
                  <Text style={styles.requestTitle}>{item.subject}</Text>
                  <Text style={styles.contractText}>{item.request_type} - {item.status}</Text>
                  {item.message ? <Text style={styles.contractText}>{item.message}</Text> : null}
                  {item.landlord_response ? <Text style={styles.responseText}>Landlord: {item.landlord_response}</Text> : null}
                </View>
              )}
              ListEmptyComponent={
                <View style={styles.emptyCard}>
                  <Text style={styles.infoText}>No service requests have been created for this booking yet.</Text>
                </View>
              }
            />
          ) : null}
        </View>
      </Modal>

      <Modal visible={selectedBookingId !== null} animationType="slide" transparent onRequestClose={closeRequestModal}>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <Text style={styles.modalTitle}>Tenant Request</Text>
            <Text style={styles.modalLabel}>Type</Text>
            <View style={styles.typeRow}>
              {(['service', 'problem', 'other'] as const).map((type) => (
                <Pressable key={type} style={[styles.typeChip, requestType === type && styles.typeChipActive]} onPress={() => setRequestType(type)}>
                  <Text style={[styles.typeChipText, requestType === type && styles.typeChipTextActive]}>{type}</Text>
                </Pressable>
              ))}
            </View>
            <Text style={styles.modalLabel}>Subject</Text>
            <TextInput style={styles.input} value={subject} onChangeText={setSubject} placeholder="Subject" />
            <Text style={styles.modalLabel}>Details</Text>
            <TextInput style={[styles.input, styles.textArea]} value={message} onChangeText={setMessage} placeholder="Describe the issue or request..." multiline />
            <View style={styles.modalActions}>
              <Pressable style={styles.secondaryButton} onPress={closeRequestModal}>
                <Text style={styles.secondaryButtonText}>Close</Text>
              </Pressable>
              <Pressable style={styles.primaryButton} onPress={submitRequest} disabled={submitting}>
                <Text style={styles.primaryButtonText}>{submitting ? 'Sending...' : 'Send Request'}</Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
    </>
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
  header: { marginBottom: 8 },
  kicker: { color: '#f58a07', fontWeight: '800', textTransform: 'uppercase', letterSpacing: 1.1, fontSize: 12 },
  title: { marginTop: 6, color: '#164d5c', fontSize: 24, fontWeight: '800' },
  error: { marginTop: 10, color: '#a12f2f', fontWeight: '700' },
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
  filterRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 },
  filterChip: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  filterChipActive: { backgroundColor: '#0f6174' },
  filterChipText: { color: '#164d5c', fontWeight: '700' },
  filterChipTextActive: { color: '#fff' },
  listContent: { padding: 18, gap: 16 },
  card: { backgroundColor: 'rgba(255,251,247,0.94)', borderRadius: 24, padding: 18, borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)' },
  image: { width: '100%', height: 180, borderRadius: 18, marginBottom: 14, backgroundColor: '#efe6da' },
  status: { alignSelf: 'flex-start', backgroundColor: 'rgba(245,138,7,0.14)', color: '#9a5a04', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 7, fontWeight: '800', fontSize: 12 },
  cardTitle: { marginTop: 12, color: '#164d5c', fontSize: 20, fontWeight: '800' },
  meta: { marginTop: 8, color: '#5f7077' },
  contractBox: { marginTop: 14, borderRadius: 18, backgroundColor: '#f7f2eb', padding: 14 },
  contractTitle: { color: '#164d5c', fontWeight: '800', marginBottom: 6 },
  contractText: { color: '#4d5c61', marginTop: 5, lineHeight: 20 },
  warningText: { marginTop: 12, color: '#9a5a04', fontWeight: '700' },
  actionRow: { marginTop: 14, flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  actionButton: { minHeight: 46, borderRadius: 15, backgroundColor: '#0f6174', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16 },
  actionButtonText: { color: '#fff', fontWeight: '800' },
  infoTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800', textAlign: 'center' },
  infoText: { color: '#5f7077', marginTop: 10, textAlign: 'center', lineHeight: 22 },
  modalShell: { flex: 1, backgroundColor: '#f4efe7' },
  modalHeader: { padding: 18, flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: 'rgba(255,250,246,0.96)' },
  modalTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800' },
  modalMeta: { marginTop: 6, color: '#5f7077' },
  closeButton: { minHeight: 44, borderRadius: 14, backgroundColor: '#0f6174', paddingHorizontal: 14, alignItems: 'center', justifyContent: 'center' },
  closeButtonText: { color: '#fff', fontWeight: '800' },
  detailContent: { padding: 18, gap: 12, paddingBottom: 28 },
  detailTop: { gap: 12 },
  detailImage: { width: '100%', height: 220, borderRadius: 22, backgroundColor: '#efe6da' },
  detailRow: { borderRadius: 18, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 14 },
  detailLabel: { color: '#5f7077', fontWeight: '700', textTransform: 'uppercase', fontSize: 11, letterSpacing: 1 },
  detailValue: { marginTop: 6, color: '#164d5c', fontSize: 17, fontWeight: '700' },
  alertBox: { borderRadius: 18, backgroundColor: '#fdeceb', padding: 14 },
  alertTitle: { color: '#a12f2f', fontWeight: '800' },
  alertText: { marginTop: 8, color: '#7c2b2b', lineHeight: 20 },
  messageCard: { borderRadius: 20, backgroundColor: '#f7f2eb', padding: 14 },
  sectionTitle: { color: '#164d5c', fontSize: 18, fontWeight: '800' },
  messageInput: {
    marginTop: 10,
    minHeight: 100,
    borderRadius: 16,
    backgroundColor: '#fff',
    borderWidth: 1,
    borderColor: 'rgba(15,97,116,0.14)',
    paddingHorizontal: 14,
    paddingVertical: 12,
    color: '#164d5c',
    textAlignVertical: 'top',
  },
  requestCard: { borderRadius: 20, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 16 },
  requestTitle: { color: '#164d5c', fontWeight: '800', fontSize: 17 },
  responseText: { marginTop: 8, color: '#0f6174', lineHeight: 20, fontWeight: '600' },
  emptyCard: { borderRadius: 20, backgroundColor: 'rgba(255,251,247,0.94)', padding: 18 },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(9,12,16,0.42)', justifyContent: 'center', padding: 18 },
  modalCard: { borderRadius: 24, backgroundColor: '#fffaf6', padding: 18 },
  modalLabel: { marginTop: 14, color: '#5f7077', fontWeight: '700' },
  typeRow: { flexDirection: 'row', gap: 8, marginTop: 10 },
  typeChip: { paddingHorizontal: 12, paddingVertical: 10, borderRadius: 999, backgroundColor: '#f2ece3' },
  typeChipActive: { backgroundColor: '#0f6174' },
  typeChipText: { color: '#164d5c', fontWeight: '700', textTransform: 'capitalize' },
  typeChipTextActive: { color: '#fff' },
  input: { marginTop: 8, minHeight: 50, borderRadius: 16, backgroundColor: '#fff', borderWidth: 1, borderColor: 'rgba(15,97,116,0.14)', paddingHorizontal: 14, paddingVertical: 12, color: '#164d5c' },
  textArea: { minHeight: 110, textAlignVertical: 'top' },
  modalActions: { marginTop: 18, flexDirection: 'row', justifyContent: 'flex-end', gap: 10 },
  primaryButton: { minHeight: 46, borderRadius: 14, paddingHorizontal: 16, backgroundColor: '#f58a07', alignItems: 'center', justifyContent: 'center' },
  primaryButtonText: { color: '#fff', fontWeight: '800' },
  secondaryButton: { minHeight: 46, borderRadius: 14, paddingHorizontal: 16, backgroundColor: '#f2ece3', alignItems: 'center', justifyContent: 'center' },
  secondaryButtonText: { color: '#164d5c', fontWeight: '800' },
});
