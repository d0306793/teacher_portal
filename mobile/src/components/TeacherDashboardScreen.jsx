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
import { getTeacherDashboard } from '../api/auth';
import { useAuth } from '../contexts/AuthContext';

export default function TeacherDashboardScreen() {
  const { token, user, signOut } = useAuth();
  const [dashboard, setDashboard] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const loadDashboard = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const response = await getTeacherDashboard(token);
      setDashboard(response.data);
    } catch (requestError) {
      setError(requestError.message || 'Unable to load your dashboard.');
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  const termLabel = dashboard?.current_term
    ? `${dashboard.current_term.term_name} · ${dashboard.current_term.academic_year}`
    : 'No current term set';

  const renderAllocation = ({ item }) => (
    <View style={styles.allocationRow}>
      <View style={styles.allocationMain}>
        <Text style={styles.className}>
          {item.class_name}{item.stream ? ` · ${item.stream}` : ''}
        </Text>
        <Text style={styles.subjectName}>{item.subject_name}</Text>
      </View>
      <View style={styles.allocationMeta}>
        {item.is_class_teacher ? <Text style={styles.classTeacher}>CLASS TEACHER</Text> : null}
        <Text style={styles.level}>{item.school_level}</Text>
      </View>
    </View>
  );

  let emptyTitle = 'No classes assigned';
  let emptyMessage = 'Your current-term class and subject allocations will appear here.';
  if (dashboard && !dashboard.teacher.has_staff_record) {
    emptyTitle = 'Staff profile not linked';
    emptyMessage = 'Ask an administrator to link your account to your staff record before class allocations can appear.';
  } else if (dashboard && !dashboard.current_term) {
    emptyTitle = 'Current term not set';
    emptyMessage = 'Ask an administrator to mark the active academic term as current.';
  }

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={styles.topBar}>
        <View>
          <Text style={styles.brand}>TEACHER PORTAL</Text>
          <Text style={styles.userName}>{user?.full_name}</Text>
        </View>
        <TouchableOpacity onPress={signOut} accessibilityRole="button" style={styles.signOut}>
          <Text style={styles.signOutText}>Sign out</Text>
        </TouchableOpacity>
      </View>

      <FlatList
        data={dashboard?.allocations ?? []}
        keyExtractor={(item) => String(item.allocation_id)}
        renderItem={renderAllocation}
        contentContainerStyle={styles.content}
        ListHeaderComponent={(
          <>
            <View style={styles.headingBlock}>
              <Text style={styles.eyebrow}>YOUR TEACHING DAY</Text>
              <Text style={styles.heading}>Good to see you, {user?.full_name?.split(' ')[0]}.</Text>
              <Text style={styles.intro}>Your assigned classes and subjects, in one place.</Text>
            </View>

            <View style={styles.termBar}>
              <Text style={styles.termCaption}>CURRENT TERM</Text>
              <Text style={styles.termValue}>{termLabel}</Text>
            </View>

            <View style={styles.sectionHeading}>
              <Text style={styles.sectionTitle}>My classes</Text>
              {!loading && dashboard?.allocations?.length ? (
                <Text style={styles.count}>{dashboard.allocations.length} allocations</Text>
              ) : null}
            </View>

            {loading ? (
              <View style={styles.stateBox}>
                <ActivityIndicator color="#147D64" />
                <Text style={styles.stateMessage}>Loading your allocations...</Text>
              </View>
            ) : error ? (
              <View style={styles.stateBox}>
                <Text style={styles.stateTitle}>Dashboard unavailable</Text>
                <Text style={styles.stateMessage}>{error}</Text>
                <TouchableOpacity onPress={loadDashboard} style={styles.retryButton}>
                  <Text style={styles.retryText}>Try again</Text>
                </TouchableOpacity>
              </View>
            ) : dashboard?.allocations?.length ? null : (
              <View style={styles.stateBox}>
                <Text style={styles.stateTitle}>{emptyTitle}</Text>
                <Text style={styles.stateMessage}>{emptyMessage}</Text>
                <TouchableOpacity onPress={loadDashboard} style={styles.retryButton}>
                  <Text style={styles.retryText}>Refresh</Text>
                </TouchableOpacity>
              </View>
            )}
          </>
        )}
        ItemSeparatorComponent={() => <View style={styles.separator} />}
        ListFooterComponent={<View style={styles.footer} />}
      />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: '#F5F7F6' },
  topBar: { minHeight: 72, paddingHorizontal: 22, paddingVertical: 14, backgroundColor: '#FFFFFF', borderBottomWidth: 1, borderBottomColor: '#E3E9E6', flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  brand: { color: '#147D64', fontSize: 11, fontWeight: '800', letterSpacing: 1 },
  userName: { color: '#172B25', fontSize: 15, fontWeight: '600', marginTop: 4 },
  signOut: { paddingVertical: 9, paddingHorizontal: 12, borderWidth: 1, borderColor: '#D0DAD5', borderRadius: 6 },
  signOutText: { color: '#344B43', fontSize: 13, fontWeight: '600' },
  content: { width: '100%', maxWidth: 920, alignSelf: 'center', paddingHorizontal: 22, paddingBottom: 28 },
  headingBlock: { paddingTop: 30, paddingBottom: 23 },
  eyebrow: { color: '#147D64', fontSize: 11, fontWeight: '800', letterSpacing: 1 },
  heading: { color: '#172B25', fontSize: 27, fontWeight: '700', marginTop: 8 },
  intro: { color: '#596C64', fontSize: 15, lineHeight: 22, marginTop: 7 },
  termBar: { backgroundColor: '#E7F1EC', borderLeftWidth: 4, borderLeftColor: '#147D64', paddingHorizontal: 16, paddingVertical: 13, marginBottom: 25 },
  termCaption: { color: '#4C6A5D', fontSize: 10, fontWeight: '800', letterSpacing: 1 },
  termValue: { color: '#173E32', fontSize: 15, fontWeight: '700', marginTop: 4 },
  sectionHeading: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: 10 },
  sectionTitle: { color: '#172B25', fontSize: 19, fontWeight: '700' },
  count: { color: '#66766F', fontSize: 12 },
  allocationRow: { minHeight: 76, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 12, paddingVertical: 15, borderBottomWidth: 1, borderBottomColor: '#DEE6E1' },
  allocationMain: { flex: 1 },
  className: { color: '#172B25', fontSize: 16, fontWeight: '700' },
  subjectName: { color: '#596C64', fontSize: 14, marginTop: 4 },
  allocationMeta: { alignItems: 'flex-end', gap: 5 },
  classTeacher: { color: '#147D64', fontSize: 9, fontWeight: '800', letterSpacing: 0.5 },
  level: { color: '#66766F', fontSize: 12 },
  stateBox: { paddingVertical: 23, paddingHorizontal: 17, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#DEE6E1', borderRadius: 6, alignItems: 'flex-start', gap: 9 },
  stateTitle: { color: '#172B25', fontSize: 16, fontWeight: '700' },
  stateMessage: { color: '#596C64', fontSize: 14, lineHeight: 21 },
  retryButton: { marginTop: 4, paddingVertical: 9, paddingHorizontal: 13, borderRadius: 5, backgroundColor: '#147D64' },
  retryText: { color: '#FFFFFF', fontSize: 13, fontWeight: '700' },
  separator: { height: 0 },
  footer: { height: 28 },
});
