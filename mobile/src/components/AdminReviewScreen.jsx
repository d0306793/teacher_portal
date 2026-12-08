import React, { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  SafeAreaView,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { getPendingTeachers, reviewTeacher } from '../api/auth';
import { useAuth } from '../contexts/AuthContext';

export default function AdminReviewScreen({ onOpenSetup }) {
  const { token, user, signOut } = useAuth();
  const [teachers, setTeachers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [reviewingId, setReviewingId] = useState(null);

  const loadPending = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const response = await getPendingTeachers(token);
      setTeachers(response.data);
    } catch (requestError) {
      setError(requestError.message || 'Unable to load pending registrations.');
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    loadPending();
  }, [loadPending]);

  const decide = async (teacher, decision) => {
    setReviewingId(teacher.user_id);
    setError('');
    try {
      await reviewTeacher(token, teacher.user_id, decision);
      await loadPending();
    } catch (requestError) {
      setError(requestError.message || 'Unable to update registration.');
    } finally {
      setReviewingId(null);
    }
  };

  const renderTeacher = ({ item }) => (
    <View style={styles.row}>
      <View style={styles.details}>
        <Text style={styles.name}>{item.full_name}</Text>
        <Text style={styles.email}>{item.email}</Text>
        {item.phone ? <Text style={styles.phone}>{item.phone}</Text> : null}
        <Text style={styles.date}>Requested {item.created_at}</Text>
      </View>
      <View style={styles.actions}>
        <TouchableOpacity
          accessibilityLabel={`Approve ${item.full_name}`}
          disabled={reviewingId !== null}
          onPress={() => decide(item, 'approve')}
          style={[styles.actionButton, styles.approveButton]}
        >
          <Text style={styles.approveText}>Approve</Text>
        </TouchableOpacity>
        <TouchableOpacity
          accessibilityLabel={`Reject ${item.full_name}`}
          disabled={reviewingId !== null}
          onPress={() => decide(item, 'reject')}
          style={[styles.actionButton, styles.rejectButton]}
        >
          <Text style={styles.rejectText}>Reject</Text>
        </TouchableOpacity>
      </View>
    </View>
  );

  return (
    <SafeAreaView style={styles.container}>
      <View style={styles.header}>
        <View>
          <Text style={styles.title}>Administrator</Text>
          <Text style={styles.subtitle}>Signed in as {user?.full_name}</Text>
        </View>
        <TouchableOpacity onPress={signOut} style={styles.signOut}>
          <Text style={styles.signOutText}>Sign out</Text>
        </TouchableOpacity>
      </View>
      <View style={styles.listHeader}>
        <Text style={styles.sectionTitle}>Teacher registrations</Text>
        <View style={styles.headerActions}>
          <TouchableOpacity onPress={onOpenSetup} accessibilityRole="button">
            <Text style={styles.refresh}>School setup</Text>
          </TouchableOpacity>
          <TouchableOpacity onPress={loadPending} accessibilityLabel="Refresh registrations">
            <Text style={styles.refresh}>Refresh</Text>
          </TouchableOpacity>
        </View>
      </View>
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {loading ? (
        <ActivityIndicator color="#2563EB" style={styles.loader} />
      ) : (
        <FlatList
          data={teachers}
          keyExtractor={(item) => String(item.user_id)}
          renderItem={renderTeacher}
          contentContainerStyle={teachers.length ? styles.list : styles.emptyList}
          ListEmptyComponent={<Text style={styles.empty}>No pending registrations.</Text>}
        />
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#F3F6FB' },
  header: { padding: 20, borderBottomWidth: 1, borderBottomColor: '#D8DEE8', flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  title: { color: '#111827', fontSize: 22, fontWeight: '700' },
  subtitle: { color: '#667085', fontSize: 14, marginTop: 4 },
  signOut: { padding: 10 },
  signOutText: { color: '#B42318', fontWeight: '600' },
  listHeader: { paddingHorizontal: 20, paddingTop: 22, paddingBottom: 12, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  headerActions: { flexDirection: 'row', alignItems: 'center', gap: 16 },
  sectionTitle: { color: '#111827', fontSize: 17, fontWeight: '700' },
  refresh: { color: '#175CD3', fontWeight: '600' },
  error: { marginHorizontal: 20, marginBottom: 12, color: '#B42318' },
  loader: { marginTop: 32 },
  list: { paddingHorizontal: 20, paddingBottom: 24 },
  emptyList: { flexGrow: 1, justifyContent: 'center', padding: 24 },
  empty: { color: '#667085', fontSize: 15, textAlign: 'center' },
  row: { backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#D8DEE8', borderRadius: 8, padding: 16, marginBottom: 12, gap: 16 },
  details: { gap: 4 },
  name: { color: '#111827', fontSize: 16, fontWeight: '700' },
  email: { color: '#344054', fontSize: 14 },
  phone: { color: '#667085', fontSize: 14 },
  date: { color: '#667085', fontSize: 12, marginTop: 4 },
  actions: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10 },
  actionButton: { borderRadius: 6, paddingVertical: 10, paddingHorizontal: 16 },
  approveButton: { backgroundColor: '#067647' },
  approveText: { color: '#FFFFFF', fontWeight: '700' },
  rejectButton: { backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#FDA29B' },
  rejectText: { color: '#B42318', fontWeight: '700' },
});
