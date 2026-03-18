import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Modal, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiClient } from '../services/api';
import { ChatMessage, Conversation, User } from '../types';

type MessageFilter = 'all' | 'unread' | 'houses' | 'recent';

export function MessagesScreen({ api, user }: { api: ApiClient; user: User }) {
  const [conversations, setConversations] = useState<Conversation[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [selectedConversation, setSelectedConversation] = useState<Conversation | null>(null);
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [messageText, setMessageText] = useState('');
  const [sending, setSending] = useState(false);
  const [chatLoading, setChatLoading] = useState(false);
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState<MessageFilter>('all');

  const loadConversations = async (asRefresh = false) => {
    try {
      setError(null);
      if (asRefresh) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
      const nextConversations = await api.conversations();
      setConversations(nextConversations);
      if (selectedConversation) {
        const refreshedConversation = nextConversations.find(
          (item) => item.house_id === selectedConversation.house_id && item.partner_id === selectedConversation.partner_id
        ) ?? null;
        setSelectedConversation(refreshedConversation);
      }
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load conversations.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  const openConversation = async (conversation: Conversation) => {
    try {
      setChatLoading(true);
      setError(null);
      setSelectedConversation(conversation);
      setMessages([]);
      const payload = await api.chat(conversation.house_id, conversation.partner_id);
      setMessages(payload.messages);
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Unable to load chat.');
    } finally {
      setChatLoading(false);
    }
  };

  const closeConversation = () => {
    setSelectedConversation(null);
    setMessages([]);
    setMessageText('');
    setChatLoading(false);
  };

  const refreshSelectedConversation = async () => {
    if (!selectedConversation) {
      return;
    }

    await openConversation(selectedConversation);
    await loadConversations(true);
  };

  const send = async () => {
    if (!selectedConversation || messageText.trim() === '') {
      return;
    }

    try {
      setSending(true);
      setError(null);
      await api.sendMessage({
        house_id: selectedConversation.house_id,
        user_id: selectedConversation.partner_id,
        message: messageText.trim(),
      });
      setMessageText('');
      await openConversation(selectedConversation);
      await loadConversations(true);
    } catch (sendError) {
      setError(sendError instanceof Error ? sendError.message : 'Unable to send message.');
    } finally {
      setSending(false);
    }
  };

  useEffect(() => {
    loadConversations();
  }, []);

  const filteredConversations = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    const now = Date.now();

    return conversations.filter((item) => {
      const matchesQuery =
        normalizedQuery === '' ||
        item.partner_name.toLowerCase().includes(normalizedQuery) ||
        item.house_title.toLowerCase().includes(normalizedQuery) ||
        item.message.toLowerCase().includes(normalizedQuery);

      if (!matchesQuery) {
        return false;
      }

      switch (filter) {
        case 'unread':
          return item.unread_count > 0;
        case 'houses':
          return item.house_title.trim() !== '';
        case 'recent':
          return now - new Date(item.sent_at).getTime() < 1000 * 60 * 60 * 24 * 3;
        default:
          return true;
      }
    });
  }, [conversations, filter, query]);

  const unreadTotal = conversations.reduce((sum, item) => sum + item.unread_count, 0);

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator color="#0f6174" size="large" />
      </View>
    );
  }

  return (
    <View style={{ flex: 1 }}>
      <FlatList
        data={filteredConversations}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadConversations(true)} />}
        contentContainerStyle={styles.listContent}
        ListHeaderComponent={
          <View style={styles.header}>
            <Text style={styles.kicker}>Direct chat</Text>
            <Text style={styles.title}>Messages</Text>
            <Text style={styles.meta}>{conversations.length} conversations | {unreadTotal} unread</Text>
            <TextInput
              style={styles.searchInput}
              value={query}
              onChangeText={setQuery}
              placeholder="Search by person, house, or message"
              placeholderTextColor="#8a979c"
            />
            <View style={styles.filterRow}>
              {([
                ['all', 'All'],
                ['unread', 'Unread'],
                ['houses', 'With House'],
                ['recent', 'Recent'],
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
          <Pressable style={[styles.card, item.unread_count > 0 && styles.cardUnread]} onPress={() => openConversation(item)}>
            <View style={styles.cardTopRow}>
              <View style={{ flex: 1 }}>
                <Text style={styles.partner}>{item.partner_name}</Text>
                <Text style={styles.house}>{item.house_title}</Text>
              </View>
              {item.unread_count > 0 ? <Text style={styles.unreadBadge}>{item.unread_count}</Text> : null}
            </View>
            <Text style={styles.preview} numberOfLines={2}>{item.message}</Text>
            <Text style={styles.date}>{new Date(item.sent_at).toLocaleString()}</Text>
          </Pressable>
        )}
        ListEmptyComponent={
          <View style={styles.centered}>
            <Text style={styles.emptyTitle}>{conversations.length ? 'No conversations match your search' : 'No messages yet'}</Text>
            <Text style={styles.emptyText}>
              {conversations.length ? 'Try another search phrase or filter.' : 'Conversations about houses will appear here.'}
            </Text>
          </View>
        }
      />

      <Modal visible={!!selectedConversation} animationType="slide" onRequestClose={closeConversation}>
        <View style={styles.modalShell}>
          <View style={styles.modalHeader}>
            <View style={{ flex: 1 }}>
              <Text style={styles.partner}>{selectedConversation?.partner_name}</Text>
              <Text style={styles.house}>{selectedConversation?.house_title}</Text>
            </View>
            <View style={styles.modalHeaderActions}>
              <Pressable style={styles.headerAction} onPress={refreshSelectedConversation} disabled={chatLoading}>
                <Text style={styles.headerActionText}>Refresh</Text>
              </Pressable>
              <Pressable onPress={closeConversation} style={styles.closeButton}>
                <Text style={styles.closeText}>Close</Text>
              </Pressable>
            </View>
          </View>

          {chatLoading ? (
            <View style={styles.centered}>
              <ActivityIndicator color="#0f6174" size="large" />
            </View>
          ) : (
            <FlatList
              data={messages}
              keyExtractor={(item) => String(item.id)}
              contentContainerStyle={styles.chatList}
              renderItem={({ item }) => (
                <View style={[styles.bubble, item.sender_id === user.id ? styles.myBubble : styles.theirBubble]}>
                  <Text style={[styles.bubbleAuthor, item.sender_id === user.id && styles.myBubbleText]}>
                    {item.sender_id === user.id ? 'You' : item.sender_name}
                  </Text>
                  <Text style={[styles.bubbleText, item.sender_id === user.id && styles.myBubbleText]}>{item.message}</Text>
                  <Text style={[styles.bubbleStamp, item.sender_id === user.id && styles.myBubbleText]}>
                    {new Date(item.sent_at).toLocaleString()}
                  </Text>
                </View>
              )}
              ListEmptyComponent={
                <View style={styles.centered}>
                  <Text style={styles.emptyText}>No messages in this conversation yet.</Text>
                </View>
              }
            />
          )}

          <View style={styles.composer}>
            <TextInput
              style={styles.composerInput}
              value={messageText}
              onChangeText={setMessageText}
              placeholder="Write a message..."
              placeholderTextColor="#8a979c"
              multiline
            />
            <Pressable style={[styles.sendButton, (sending || chatLoading) && styles.sendButtonDisabled]} onPress={send} disabled={sending || chatLoading}>
              <Text style={styles.sendButtonText}>{sending ? 'Sending...' : 'Send'}</Text>
            </Pressable>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  centered: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24 },
  listContent: { padding: 18, gap: 14 },
  header: { marginBottom: 8 },
  kicker: { color: '#f58a07', fontWeight: '800', textTransform: 'uppercase', letterSpacing: 1.1, fontSize: 12 },
  title: { marginTop: 6, color: '#164d5c', fontSize: 24, fontWeight: '800' },
  meta: { marginTop: 8, color: '#5f7077' },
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
  card: { borderRadius: 22, backgroundColor: 'rgba(255,251,247,0.94)', borderWidth: 1, borderColor: 'rgba(15,97,116,0.12)', padding: 16 },
  cardUnread: { borderColor: 'rgba(245,138,7,0.45)', backgroundColor: '#fff8ef' },
  cardTopRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  partner: { color: '#164d5c', fontWeight: '800', fontSize: 18 },
  house: { marginTop: 4, color: '#0f6174', fontWeight: '700' },
  preview: { marginTop: 8, color: '#5f7077', lineHeight: 20 },
  date: { marginTop: 10, color: '#5f7077', fontSize: 12 },
  unreadBadge: {
    minWidth: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: '#f58a07',
    color: '#fff',
    textAlign: 'center',
    lineHeight: 28,
    fontWeight: '800',
    overflow: 'hidden',
    paddingHorizontal: 6,
  },
  emptyTitle: { color: '#164d5c', fontSize: 22, fontWeight: '800', textAlign: 'center' },
  emptyText: { color: '#5f7077', marginTop: 10, textAlign: 'center', lineHeight: 22 },
  modalShell: { flex: 1, backgroundColor: '#f4efe7' },
  modalHeader: { padding: 18, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: 'rgba(255,250,246,0.96)', gap: 12 },
  modalHeaderActions: { flexDirection: 'row', gap: 8, alignItems: 'center' },
  headerAction: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 14, backgroundColor: '#f2ece3' },
  headerActionText: { color: '#164d5c', fontWeight: '800' },
  closeButton: { paddingHorizontal: 14, paddingVertical: 10, borderRadius: 14, backgroundColor: '#0f6174' },
  closeText: { color: '#fff', fontWeight: '800' },
  chatList: { padding: 18, gap: 12 },
  bubble: { maxWidth: '82%', padding: 14, borderRadius: 18 },
  myBubble: { alignSelf: 'flex-end', backgroundColor: '#0f6174' },
  theirBubble: { alignSelf: 'flex-start', backgroundColor: '#f7f2eb' },
  bubbleAuthor: { fontWeight: '800', color: '#164d5c', marginBottom: 6 },
  bubbleText: { color: '#164d5c', lineHeight: 20 },
  myBubbleText: { color: '#fff' },
  bubbleStamp: { marginTop: 8, fontSize: 11, opacity: 0.8 },
  composer: { padding: 16, flexDirection: 'row', gap: 10, alignItems: 'flex-end', backgroundColor: 'rgba(255,250,246,0.96)' },
  composerInput: { flex: 1, minHeight: 48, maxHeight: 110, borderRadius: 16, backgroundColor: '#fffdfb', borderWidth: 1, borderColor: 'rgba(15,97,116,0.14)', paddingHorizontal: 14, paddingVertical: 12, color: '#164d5c' },
  sendButton: { minHeight: 48, borderRadius: 16, backgroundColor: '#f58a07', paddingHorizontal: 18, justifyContent: 'center' },
  sendButtonDisabled: { opacity: 0.7 },
  sendButtonText: { color: '#fff', fontWeight: '800' },
});
