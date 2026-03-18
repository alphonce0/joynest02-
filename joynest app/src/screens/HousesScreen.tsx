import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Image, Modal, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiClient } from '../services/api';
import { House, HouseDetails, User } from '../types';

type ListingFilter = 'all' | 'house' | 'room' | 'available';

export function HousesScreen({ api, user }: { api: ApiClient; user: User }) {
  const [houses, setHouses] = useState<House[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [selectedHouse, setSelectedHouse] = useState<HouseDetails | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState<ListingFilter>('all');
  const [contactMessage, setContactMessage] = useState('');
  const [sendingMessage, setSendingMessage] = useState(false);

  const loadHouses = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
      setHouses(await api.listHouses());
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load houses.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  useEffect(() => {
    loadHouses();
  }, []);

  const filteredHouses = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();

    return houses.filter((house) => {
      const matchesQuery =
        normalizedQuery === '' ||
        house.title.toLowerCase().includes(normalizedQuery) ||
        house.location.toLowerCase().includes(normalizedQuery) ||
        house.description.toLowerCase().includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      switch (filter) {
        case 'house':
          return house.rental_type !== 'room';
        case 'room':
          return house.rental_type === 'room';
        case 'available':
          return house.status_name.toLowerCase() === 'available' || house.available_room_count > 0;
        default:
          return true;
      }
    });
  }, [filter, houses, query]);

  const handleBook = async (house: House) => {
    try {
      setMessage(null);
      setError(null);
      await api.createBooking({ house_id: house.id });
      setMessage(`Booking request sent for ${house.title}.`);
    } catch (bookError) {
      setError(bookError instanceof Error ? bookError.message : 'Unable to create booking.');
    }
  };

  const openHouse = async (houseId: number) => {
    try {
      setDetailLoading(true);
      setError(null);
      setSelectedHouse(await api.houseDetails(houseId));
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load house details.');
    } finally {
      setDetailLoading(false);
    }
  };

  const handleRoomBooking = async (roomId: number) => {
    try {
      setMessage(null);
      setError(null);
      await api.createBooking({ room_id: roomId });
      setMessage('Room booking request sent successfully.');
      if (selectedHouse) {
        setSelectedHouse(await api.houseDetails(selectedHouse.house.id));
      }
    } catch (bookError) {
      setError(bookError instanceof Error ? bookError.message : 'Unable to create room booking.');
    }
  };

  const closeHouseModal = () => {
    setSelectedHouse(null);
    setContactMessage('');
  };

  const sendLandlordMessage = async () => {
    if (!selectedHouse || contactMessage.trim() === '') {
      setError('Write a short message before contacting the landlord.');
      return;
    }

    try {
      setSendingMessage(true);
      setError(null);
      setMessage(null);
      await api.sendMessage({
        house_id: selectedHouse.house.id,
        user_id: selectedHouse.house.owner_id,
        message: contactMessage.trim(),
      });
      setContactMessage('');
      setMessage(`Message sent to ${selectedHouse.house.owner_name || 'the landlord'}.`);
    } catch (messageError) {
      setError(messageError instanceof Error ? messageError.message : 'Unable to send landlord message.');
    } finally {
      setSendingMessage(false);
    }
  };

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
        data={filteredHouses}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadHouses(true)} />}
        ListHeaderComponent={
          <View style={styles.header}>
            <Text style={styles.kicker}>Hello {user.name}</Text>
            <Text style={styles.title}>Browse houses from the mobile app</Text>
            <Text style={styles.text}>This app reads live houses from the current JoyNest backend.</Text>
            <TextInput
              style={styles.searchInput}
              value={query}
              onChangeText={setQuery}
              placeholder="Search by title, location, or description"
              placeholderTextColor="#8a979c"
            />
            <View style={styles.filterRow}>
              {([
                ['all', 'All'],
                ['house', 'Houses'],
                ['room', 'Rooms'],
                ['available', 'Available'],
              ] as const).map(([value, label]) => (
                <Pressable key={value} style={[styles.filterChip, filter === value && styles.filterChipActive]} onPress={() => setFilter(value)}>
                  <Text style={[styles.filterChipText, filter === value && styles.filterChipTextActive]}>{label}</Text>
                </Pressable>
              ))}
            </View>
            {message ? <Text style={styles.success}>{message}</Text> : null}
            {error ? <Text style={styles.error}>{error}</Text> : null}
          </View>
        }
        contentContainerStyle={styles.listContent}
        renderItem={({ item }) => {
          const isRoom = item.rental_type === 'room';
          const canBookWholeHouse = user.user_type === 'tenant' && !isRoom && item.status_name.toLowerCase() === 'available';

          return (
            <View style={styles.card}>
              <Image source={{ uri: item.image_url || 'https://via.placeholder.com/800x500?text=JoyNest' }} resizeMode="cover" style={styles.image} />
              <View style={styles.cardBody}>
                <Text style={styles.status}>{isRoom ? `${item.available_room_count}/${item.room_count} rooms left` : item.status_name}</Text>
                <Text style={styles.cardTitle}>{item.title}</Text>
                <Text style={styles.meta}>{item.location} - {item.price.toLocaleString()} TZS</Text>
                <Text style={styles.description} numberOfLines={3}>{item.description || 'No description available yet.'}</Text>
                <Text style={styles.meta}>{isRoom ? 'Single rooms' : 'Whole house'} - {item.duration_type || 'Flexible duration'}</Text>
                <Pressable style={styles.secondaryButton} onPress={() => openHouse(item.id)}>
                  <Text style={styles.secondaryButtonText}>{isRoom ? 'View Rooms' : 'View Details'}</Text>
                </Pressable>
                {canBookWholeHouse ? (
                  <Pressable style={styles.button} onPress={() => handleBook(item)}>
                    <Text style={styles.buttonText}>Book This House</Text>
                  </Pressable>
                ) : !isRoom ? (
                  <View style={styles.secondaryButtonMuted}>
                    <Text style={styles.secondaryButtonText}>Not available for direct booking</Text>
                  </View>
                ) : null}
              </View>
            </View>
          );
        }}
        ListEmptyComponent={
          <View style={styles.centered}>
            <Text style={styles.emptyText}>No listings match the current search.</Text>
          </View>
        }
      />

      <Modal visible={selectedHouse !== null} animationType="slide" onRequestClose={closeHouseModal}>
        <View style={styles.modalShell}>
          <View style={styles.modalHeader}>
            <View style={{ flex: 1 }}>
              <Text style={styles.cardTitle}>{selectedHouse?.house.title}</Text>
              <Text style={styles.meta}>{selectedHouse?.house.location}</Text>
            </View>
            <Pressable onPress={closeHouseModal} style={styles.closeButton}>
              <Text style={styles.closeText}>Close</Text>
            </Pressable>
          </View>

          {detailLoading ? (
            <View style={styles.centered}>
              <ActivityIndicator color="#0f6174" size="large" />
            </View>
          ) : selectedHouse ? (
            <FlatList
              data={selectedHouse.rooms}
              keyExtractor={(item) => String(item.id)}
              ListHeaderComponent={
                <View style={styles.detailContent}>
                  <Image
                    source={{ uri: selectedHouse.images[0] || selectedHouse.house.image_url || 'https://via.placeholder.com/800x500?text=JoyNest' }}
                    style={styles.detailImage}
                    resizeMode="cover"
                  />
                  <Text style={styles.description}>{selectedHouse.house.description || 'No description available yet.'}</Text>
                  <Text style={styles.meta}>
                    Owner: {selectedHouse.house.owner_name || 'JoyNest Landlord'}
                    {selectedHouse.house.owner_phone ? ` - ${selectedHouse.house.owner_phone}` : ''}
                  </Text>
                  {user.user_type === 'tenant' ? (
                    <View style={styles.contactCard}>
                      <Text style={styles.contactTitle}>Message the landlord</Text>
                      <TextInput
                        style={[styles.searchInput, styles.messageInput]}
                        value={contactMessage}
                        onChangeText={setContactMessage}
                        placeholder="Ask about availability, amenities, or move-in details"
                        placeholderTextColor="#8a979c"
                        multiline
                      />
                      <Pressable style={styles.secondaryButton} onPress={sendLandlordMessage} disabled={sendingMessage}>
                        <Text style={styles.secondaryButtonText}>{sendingMessage ? 'Sending...' : 'Send Message'}</Text>
                      </Pressable>
                    </View>
                  ) : null}
                  {selectedHouse.house.rental_type !== 'room' ? (
                    <Pressable style={styles.button} onPress={() => handleBook(selectedHouse.house)}>
                      <Text style={styles.buttonText}>Book This House</Text>
                    </Pressable>
                  ) : (
                    <Text style={styles.sectionTitle}>Available Rooms</Text>
                  )}
                </View>
              }
              contentContainerStyle={styles.detailList}
              renderItem={({ item }) => (
                <View style={styles.roomCard}>
                  <Text style={styles.roomName}>{item.room_name}</Text>
                  <Text style={styles.meta}>{item.price.toLocaleString()} TZS - {item.status_name}</Text>
                  {user.user_type === 'tenant' && item.status_name.toLowerCase() === 'available' ? (
                    <Pressable style={styles.button} onPress={() => handleRoomBooking(item.id)}>
                      <Text style={styles.buttonText}>Book This Room</Text>
                    </Pressable>
                  ) : null}
                </View>
              )}
              ListEmptyComponent={
                selectedHouse.house.rental_type === 'room' ? (
                  <View style={styles.centered}>
                    <Text style={styles.emptyText}>No rooms available right now.</Text>
                  </View>
                ) : null
              }
            />
          ) : null}
        </View>
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  centered: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24 },
  listContent: { padding: 18, gap: 16 },
  header: { marginBottom: 8 },
  kicker: { color: '#f58a07', fontWeight: '800', textTransform: 'uppercase', letterSpacing: 1.1, fontSize: 12 },
  title: { marginTop: 6, color: '#164d5c', fontSize: 24, fontWeight: '800' },
  text: { marginTop: 8, color: '#5f7077', lineHeight: 21 },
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
  success: { marginTop: 10, color: '#1f7c58', fontWeight: '700' },
  error: { marginTop: 10, color: '#a12f2f', fontWeight: '700' },
  card: { overflow: 'hidden', borderRadius: 24, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)' },
  image: { width: '100%', height: 190, backgroundColor: '#efe6da' },
  cardBody: { padding: 16 },
  status: { alignSelf: 'flex-start', backgroundColor: 'rgba(15,97,116,0.1)', color: '#0f6174', fontWeight: '800', fontSize: 12, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 7 },
  cardTitle: { marginTop: 12, color: '#164d5c', fontSize: 20, fontWeight: '800' },
  meta: { marginTop: 8, color: '#5f7077', fontWeight: '600' },
  description: { marginTop: 10, color: '#4d5c61', lineHeight: 21 },
  button: { marginTop: 14, minHeight: 48, borderRadius: 15, backgroundColor: '#0f6174', justifyContent: 'center', alignItems: 'center' },
  buttonText: { color: '#fff', fontWeight: '800' },
  secondaryButton: { marginTop: 14, minHeight: 48, borderRadius: 15, backgroundColor: '#f6f1ea', justifyContent: 'center', alignItems: 'center', paddingHorizontal: 12 },
  secondaryButtonMuted: { marginTop: 10, minHeight: 44, borderRadius: 15, backgroundColor: '#f2ece3', justifyContent: 'center', alignItems: 'center', paddingHorizontal: 12 },
  secondaryButtonText: { color: '#5f7077', fontWeight: '700', textAlign: 'center' },
  modalShell: { flex: 1, backgroundColor: '#f4efe7' },
  modalHeader: { padding: 18, flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: 'rgba(255,250,246,0.96)' },
  closeButton: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 14, backgroundColor: '#0f6174' },
  closeText: { color: '#fff', fontWeight: '800' },
  detailContent: { padding: 18, gap: 12 },
  detailImage: { width: '100%', height: 220, borderRadius: 24, backgroundColor: '#efe6da' },
  contactCard: { marginTop: 4, borderRadius: 20, backgroundColor: '#f7f2eb', padding: 14 },
  contactTitle: { color: '#164d5c', fontSize: 16, fontWeight: '800' },
  messageInput: { minHeight: 100, textAlignVertical: 'top' },
  detailList: { paddingBottom: 24 },
  sectionTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800', marginTop: 6 },
  roomCard: { marginHorizontal: 18, marginTop: 12, borderRadius: 20, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 16 },
  roomName: { color: '#164d5c', fontSize: 18, fontWeight: '800' },
  emptyText: { color: '#5f7077', textAlign: 'center', lineHeight: 22 },
});
