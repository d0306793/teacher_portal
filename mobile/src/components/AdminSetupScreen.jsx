import React, { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  SafeAreaView,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import {
  createAdminAllocation,
  createAdminClass,
  createAdminStaff,
  createAdminSubject,
  createAdminTerm,
  getAdminAllocations,
  getAdminClasses,
  getAdminStaff,
  getAdminSubjects,
  getAdminTeachers,
  getAdminTerms,
  linkTeacherStaff,
  setAdminCurrentTerm,
} from '../api/auth';
import { useAuth } from '../contexts/AuthContext';

const emptyTerm = { academic_year: '', term_name: 'Term 1', start_date: '', end_date: '' };
const emptyStaff = { staff_no: '', first_name: '', last_name: '', gender: 'Female', phone: '', email: '' };
const emptyClass = { class_name: '', stream: '', school_level: 'Primary', capacity: '' };
const emptySubject = { subject_code: '', subject_name: '', school_level: 'Primary', is_core: true };

export default function AdminSetupScreen({ onBack }) {
  const { token, user, signOut } = useAuth();
  const [terms, setTerms] = useState([]);
  const [teachers, setTeachers] = useState([]);
  const [staff, setStaff] = useState([]);
  const [classes, setClasses] = useState([]);
  const [subjects, setSubjects] = useState([]);
  const [allocations, setAllocations] = useState([]);
  const [termForm, setTermForm] = useState(emptyTerm);
  const [staffForm, setStaffForm] = useState(emptyStaff);
  const [classForm, setClassForm] = useState(emptyClass);
  const [subjectForm, setSubjectForm] = useState(emptySubject);
  const [allocationTermId, setAllocationTermId] = useState(null);
  const [allocationStaffId, setAllocationStaffId] = useState(null);
  const [allocationClassId, setAllocationClassId] = useState(null);
  const [allocationSubjectId, setAllocationSubjectId] = useState(null);
  const [isClassTeacher, setIsClassTeacher] = useState(false);
  const [teacherId, setTeacherId] = useState(null);
  const [staffId, setStaffId] = useState(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const refresh = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [termResult, teacherResult, staffResult, classResult, subjectResult] = await Promise.all([
        getAdminTerms(token), getAdminTeachers(token), getAdminStaff(token),
        getAdminClasses(token), getAdminSubjects(token),
      ]);
      setTerms(termResult.data);
      setTeachers(teacherResult.data);
      setStaff(staffResult.data);
      setClasses(classResult.data);
      setSubjects(subjectResult.data);
      const preferredTerm = termResult.data.find((term) => term.is_current) || termResult.data[0];
      if (preferredTerm && !termResult.data.some((term) => String(term.term_id) === String(allocationTermId))) {
        setAllocationTermId(String(preferredTerm.term_id));
      }
    } catch (requestError) {
      setError(requestError.message || 'Unable to load school setup.');
    } finally {
      setLoading(false);
    }
  }, [allocationTermId, token]);

  useEffect(() => { refresh(); }, [refresh]);

  useEffect(() => {
    if (!allocationTermId) {
      setAllocations([]);
      return;
    }
    getAdminAllocations(token, allocationTermId)
      .then((result) => setAllocations(result.data))
      .catch((requestError) => setError(requestError.message || 'Unable to load term allocations.'));
  }, [allocationTermId, token]);

  const runAction = async (action, successMessage) => {
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await action();
      setNotice(successMessage);
      await refresh();
      return true;
    } catch (requestError) {
      setError(requestError.message || 'The setup change could not be saved.');
      return false;
    } finally {
      setBusy(false);
    }
  };

  const addTerm = () => runAction(async () => {
    await createAdminTerm(token, termForm);
    setTermForm(emptyTerm);
  }, 'Academic term added.');

  const changeCurrentTerm = (term) => runAction(
    () => setAdminCurrentTerm(token, term.term_id),
    `${term.term_name} ${term.academic_year} is now current.`,
  );

  const addStaff = () => runAction(async () => {
    await createAdminStaff(token, staffForm);
    setStaffForm(emptyStaff);
  }, 'Teaching staff record added.');

  const addClass = () => runAction(async () => {
    const capacity = classForm.capacity.trim();
    await createAdminClass(token, {
      ...classForm,
      stream: classForm.stream.trim() || null,
      capacity: capacity ? Number(capacity) : null,
    });
    setClassForm(emptyClass);
  }, 'Class created.');

  const addSubject = () => runAction(async () => {
    await createAdminSubject(token, subjectForm);
    setSubjectForm(emptySubject);
  }, 'Subject created.');

  const addAllocation = () => {
    if (!allocationTermId || !allocationStaffId || !allocationClassId || !allocationSubjectId) {
      setError('Select a term, teacher, class, and subject before creating an allocation.');
      return;
    }
    runAction(async () => {
      await createAdminAllocation(token, allocationTermId, {
        staff_id: allocationStaffId,
        class_id: allocationClassId,
        subject_id: allocationSubjectId,
        is_class_teacher: isClassTeacher,
      });
      setAllocationStaffId(null);
      setAllocationClassId(null);
      setAllocationSubjectId(null);
      setIsClassTeacher(false);
    }, 'Class and subject allocated to staff.');
  };

  const linkSelected = async () => {
    if (!teacherId || !staffId) {
      setError('Choose an approved teacher and an unlinked staff record.');
      return;
    }
    const linked = await runAction(
      () => linkTeacherStaff(token, teacherId, staffId),
      'Teacher account linked to the staff record.',
    );
    if (linked) {
      setTeacherId(null);
      setStaffId(null);
    }
  };

  const unlinkedTeachers = teachers.filter((teacher) => teacher.linked_id === null);
  const unlinkedStaff = staff.filter((record) => record.linked_user_id === null);
  const linkedTeachingStaff = staff.filter((record) => record.linked_user_id !== null);

  const input = (label, value, onChangeText, placeholder, extra = {}) => (
    <View style={styles.field}>
      <Text style={styles.label}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        style={styles.input}
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        {...extra}
      />
    </View>
  );

  const choiceRow = (values, selected, choose) => (
    <View style={styles.choiceRow}>
      {values.map((value) => (
        <TouchableOpacity
          key={value}
          onPress={() => choose(value)}
          style={[styles.choice, selected === value && styles.choiceActive]}
        >
          <Text style={[styles.choiceLabel, selected === value && styles.choiceLabelActive]}>{value}</Text>
        </TouchableOpacity>
      ))}
    </View>
  );

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={styles.header}>
        <View style={styles.headerText}>
          <Text style={styles.brand}>TEACHER PORTAL</Text>
          <Text style={styles.title}>School setup</Text>
          <Text style={styles.subtitle}>Administrator · {user?.full_name}</Text>
        </View>
        <View style={styles.headerActions}>
          <TouchableOpacity onPress={onBack} style={styles.textButton}>
            <Text style={styles.backText}>Registrations</Text>
          </TouchableOpacity>
          <TouchableOpacity onPress={signOut} style={styles.textButton}>
            <Text style={styles.signOutText}>Sign out</Text>
          </TouchableOpacity>
        </View>
      </View>

      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {notice ? <Text accessibilityLiveRegion="polite" style={styles.notice}>{notice}</Text> : null}
      {loading ? <ActivityIndicator color="#147D64" style={styles.loader} /> : (
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Academic terms</Text>
              <Text style={styles.muted}>{terms.length} total</Text>
            </View>
            <View style={styles.form}>
              {input('Academic year', termForm.academic_year, (value) => setTermForm({ ...termForm, academic_year: value }), '2026/2027')}
              <Text style={styles.label}>Term name</Text>
              {choiceRow(['Term 1', 'Term 2', 'Term 3'], termForm.term_name, (value) => setTermForm({ ...termForm, term_name: value }))}
              <View style={styles.twoColumns}>
                {input('Start date', termForm.start_date, (value) => setTermForm({ ...termForm, start_date: value }), 'YYYY-MM-DD', { autoCapitalize: 'none' })}
                {input('End date', termForm.end_date, (value) => setTermForm({ ...termForm, end_date: value }), 'YYYY-MM-DD', { autoCapitalize: 'none' })}
              </View>
              <TouchableOpacity disabled={busy} onPress={addTerm} style={styles.primaryButton}>
                <Text style={styles.primaryText}>{busy ? 'Saving...' : 'Add term'}</Text>
              </TouchableOpacity>
            </View>
            {terms.length ? terms.map((term) => (
              <View key={term.term_id} style={styles.recordRow}>
                <View style={styles.recordMain}>
                  <Text style={styles.recordTitle}>{term.term_name} · {term.academic_year}</Text>
                  <Text style={styles.muted}>{term.start_date} to {term.end_date}</Text>
                </View>
                {term.is_current
                  ? <Text style={styles.currentBadge}>CURRENT</Text>
                  : <TouchableOpacity disabled={busy} onPress={() => changeCurrentTerm(term)} style={styles.outlineButton}><Text style={styles.outlineText}>Make current</Text></TouchableOpacity>}
              </View>
            )) : <Text style={styles.empty}>No terms added.</Text>}
          </View>

          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Teaching staff</Text>
              <Text style={styles.muted}>{staff.length} active</Text>
            </View>
            <View style={styles.form}>
              {input('Staff number', staffForm.staff_no, (value) => setStaffForm({ ...staffForm, staff_no: value }), 'e.g. TCH-004')}
              <View style={styles.twoColumns}>
                {input('First name', staffForm.first_name, (value) => setStaffForm({ ...staffForm, first_name: value }), 'First name')}
                {input('Last name', staffForm.last_name, (value) => setStaffForm({ ...staffForm, last_name: value }), 'Last name')}
              </View>
              <Text style={styles.label}>Gender</Text>
              {choiceRow(['Female', 'Male'], staffForm.gender, (value) => setStaffForm({ ...staffForm, gender: value }))}
              {input('Email (optional)', staffForm.email, (value) => setStaffForm({ ...staffForm, email: value }), 'name@school.org', { keyboardType: 'email-address', autoCapitalize: 'none' })}
              {input('Phone (optional)', staffForm.phone, (value) => setStaffForm({ ...staffForm, phone: value }), 'Phone number', { keyboardType: 'phone-pad' })}
              <TouchableOpacity disabled={busy} onPress={addStaff} style={styles.primaryButton}>
                <Text style={styles.primaryText}>{busy ? 'Saving...' : 'Add teaching staff'}</Text>
              </TouchableOpacity>
            </View>
            {staff.length ? staff.map((record) => (
              <View key={record.staff_id} style={styles.recordRow}>
                <View style={styles.recordMain}>
                  <Text style={styles.recordTitle}>{record.first_name} {record.last_name}</Text>
                  <Text style={styles.muted}>{record.staff_no} · {record.linked_teacher_name || 'Not linked'}</Text>
                </View>
              </View>
            )) : <Text style={styles.empty}>No active teaching staff records.</Text>}
          </View>

          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Link teacher accounts</Text>
              <Text style={styles.muted}>{unlinkedTeachers.length} unlinked</Text>
            </View>
            <Text style={styles.help}>Only approved teacher accounts and unlinked active teaching staff are available.</Text>
            <Text style={styles.label}>Approved teacher</Text>
            <View style={styles.options}>
              {unlinkedTeachers.length ? unlinkedTeachers.map((teacher) => (
                <TouchableOpacity key={teacher.user_id} onPress={() => setTeacherId(teacher.user_id)} style={[styles.option, teacherId === teacher.user_id && styles.optionActive]}>
                  <Text style={styles.recordTitle}>{teacher.full_name}</Text>
                  <Text style={styles.muted}>{teacher.email}</Text>
                </TouchableOpacity>
              )) : <Text style={styles.empty}>No unlinked approved teachers.</Text>}
            </View>
            <Text style={styles.label}>Unlinked teaching staff</Text>
            <View style={styles.options}>
              {unlinkedStaff.length ? unlinkedStaff.map((record) => (
                <TouchableOpacity key={record.staff_id} onPress={() => setStaffId(record.staff_id)} style={[styles.option, staffId === record.staff_id && styles.optionActive]}>
                  <Text style={styles.recordTitle}>{record.first_name} {record.last_name}</Text>
                  <Text style={styles.muted}>{record.staff_no}</Text>
                </TouchableOpacity>
              )) : <Text style={styles.empty}>No unlinked staff records. Add one above.</Text>}
            </View>
            <TouchableOpacity disabled={busy} onPress={linkSelected} style={styles.primaryButton}>
              <Text style={styles.primaryText}>{busy ? 'Saving...' : 'Link selected account'}</Text>
            </TouchableOpacity>
          </View>

          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Classes</Text>
              <Text style={styles.muted}>{classes.length} total</Text>
            </View>
            <View style={styles.form}>
              {input('Class name', classForm.class_name, (value) => setClassForm({ ...classForm, class_name: value }), 'e.g. Primary 6')}
              {input('Stream (optional)', classForm.stream, (value) => setClassForm({ ...classForm, stream: value }), 'e.g. Red')}
              <Text style={styles.label}>School level</Text>
              {choiceRow(['Nursery', 'Primary', 'Secondary'], classForm.school_level, (value) => setClassForm({ ...classForm, school_level: value }))}
              {input('Capacity (optional)', classForm.capacity, (value) => setClassForm({ ...classForm, capacity: value }), 'e.g. 40', { keyboardType: 'number-pad' })}
              <TouchableOpacity disabled={busy} onPress={addClass} style={styles.primaryButton}>
                <Text style={styles.primaryText}>{busy ? 'Saving...' : 'Add class'}</Text>
              </TouchableOpacity>
            </View>
            {classes.length ? classes.map((classroom) => (
              <View key={classroom.class_id} style={styles.recordRow}>
                <View style={styles.recordMain}>
                  <Text style={styles.recordTitle}>{classroom.class_name}{classroom.stream ? ` · ${classroom.stream}` : ''}</Text>
                  <Text style={styles.muted}>{classroom.school_level}{classroom.capacity ? ` · Capacity ${classroom.capacity}` : ''}</Text>
                </View>
              </View>
            )) : <Text style={styles.empty}>No classes added.</Text>}
          </View>

          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Subjects</Text>
              <Text style={styles.muted}>{subjects.length} total</Text>
            </View>
            <View style={styles.form}>
              {input('Subject code', subjectForm.subject_code, (value) => setSubjectForm({ ...subjectForm, subject_code: value.toUpperCase() }), 'e.g. ENG-PRI')}
              {input('Subject name', subjectForm.subject_name, (value) => setSubjectForm({ ...subjectForm, subject_name: value }), 'e.g. English')}
              <Text style={styles.label}>School level</Text>
              {choiceRow(['Nursery', 'Primary', 'Secondary'], subjectForm.school_level, (value) => setSubjectForm({ ...subjectForm, school_level: value }))}
              <Text style={styles.label}>Subject category</Text>
              {choiceRow(['Core', 'Optional'], subjectForm.is_core ? 'Core' : 'Optional', (value) => setSubjectForm({ ...subjectForm, is_core: value === 'Core' }))}
              <TouchableOpacity disabled={busy} onPress={addSubject} style={styles.primaryButton}>
                <Text style={styles.primaryText}>{busy ? 'Saving...' : 'Add subject'}</Text>
              </TouchableOpacity>
            </View>
            {subjects.length ? subjects.map((subject) => (
              <View key={subject.subject_id} style={styles.recordRow}>
                <View style={styles.recordMain}>
                  <Text style={styles.recordTitle}>{subject.subject_name}</Text>
                  <Text style={styles.muted}>{subject.subject_code} · {subject.school_level} · {subject.is_core ? 'Core' : 'Optional'}</Text>
                </View>
              </View>
            )) : <Text style={styles.empty}>No subjects added.</Text>}
          </View>

          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Class allocations</Text>
              <Text style={styles.muted}>{allocations.length} for selected term</Text>
            </View>
            <Text style={styles.label}>Academic term</Text>
            <View style={styles.options}>
              {terms.map((term) => (
                <TouchableOpacity key={term.term_id} onPress={() => setAllocationTermId(String(term.term_id))} style={[styles.option, String(term.term_id) === String(allocationTermId) && styles.optionActive]}>
                  <Text style={styles.recordTitle}>{term.term_name} · {term.academic_year}{term.is_current ? ' · Current' : ''}</Text>
                </TouchableOpacity>
              ))}
            </View>
            <Text style={styles.label}>Teaching staff</Text>
            <View style={styles.options}>
              {linkedTeachingStaff.length ? linkedTeachingStaff.map((record) => (
                <TouchableOpacity key={record.staff_id} onPress={() => setAllocationStaffId(String(record.staff_id))} style={[styles.option, String(record.staff_id) === String(allocationStaffId) && styles.optionActive]}>
                  <Text style={styles.recordTitle}>{record.first_name} {record.last_name} · {record.staff_no}</Text>
                </TouchableOpacity>
              )) : <Text style={styles.empty}>Link an approved teacher account to staff before creating allocations.</Text>}
            </View>
            <Text style={styles.label}>Class</Text>
            <View style={styles.options}>
              {classes.length ? classes.map((classroom) => (
                <TouchableOpacity key={classroom.class_id} onPress={() => setAllocationClassId(String(classroom.class_id))} style={[styles.option, String(classroom.class_id) === String(allocationClassId) && styles.optionActive]}>
                  <Text style={styles.recordTitle}>{classroom.class_name}{classroom.stream ? ` · ${classroom.stream}` : ''}</Text>
                  <Text style={styles.muted}>{classroom.school_level}</Text>
                </TouchableOpacity>
              )) : <Text style={styles.empty}>Add a class first.</Text>}
            </View>
            <Text style={styles.label}>Subject</Text>
            <View style={styles.options}>
              {subjects.length ? subjects.map((subject) => (
                <TouchableOpacity key={subject.subject_id} onPress={() => setAllocationSubjectId(String(subject.subject_id))} style={[styles.option, String(subject.subject_id) === String(allocationSubjectId) && styles.optionActive]}>
                  <Text style={styles.recordTitle}>{subject.subject_name} · {subject.school_level}</Text>
                </TouchableOpacity>
              )) : <Text style={styles.empty}>Add a subject first.</Text>}
            </View>
            <Text style={styles.label}>Class teacher</Text>
            {choiceRow(['No', 'Yes'], isClassTeacher ? 'Yes' : 'No', (value) => setIsClassTeacher(value === 'Yes'))}
            <TouchableOpacity disabled={busy} onPress={addAllocation} style={styles.primaryButton}>
              <Text style={styles.primaryText}>{busy ? 'Saving...' : 'Create allocation'}</Text>
            </TouchableOpacity>
            {allocations.length ? allocations.map((allocation) => (
              <View key={allocation.allocation_id} style={styles.recordRow}>
                <View style={styles.recordMain}>
                  <Text style={styles.recordTitle}>{allocation.class_name}{allocation.stream ? ` · ${allocation.stream}` : ''} · {allocation.subject_name}</Text>
                  <Text style={styles.muted}>{allocation.first_name} {allocation.last_name} · {allocation.staff_no}{allocation.is_class_teacher ? ' · Class teacher' : ''}</Text>
                </View>
              </View>
            )) : <Text style={styles.empty}>No allocations for this term.</Text>}
          </View>
        </ScrollView>
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: '#F4F7F5' },
  header: { minHeight: 75, paddingHorizontal: 18, paddingVertical: 12, backgroundColor: '#FFFFFF', borderBottomWidth: 1, borderBottomColor: '#DCE6DF', flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  headerText: { flexShrink: 1 },
  brand: { color: '#147D64', fontSize: 10, fontWeight: '800', letterSpacing: 1 },
  title: { color: '#17332A', fontSize: 19, fontWeight: '700', marginTop: 3 },
  subtitle: { color: '#65776E', fontSize: 11, marginTop: 2 },
  headerActions: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  textButton: { padding: 8 },
  backText: { color: '#147D64', fontSize: 12, fontWeight: '700' },
  signOutText: { color: '#B42318', fontSize: 12, fontWeight: '700' },
  content: { width: '100%', maxWidth: 940, alignSelf: 'center', padding: 16, paddingBottom: 32, gap: 14 },
  section: { backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#DCE6DF', borderRadius: 7, padding: 16 },
  sectionHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: 12 },
  sectionTitle: { color: '#17332A', fontSize: 17, fontWeight: '700' },
  form: { gap: 8, paddingBottom: 12 },
  field: { flex: 1, gap: 6 },
  label: { color: '#344B41', fontSize: 12, fontWeight: '700', marginTop: 4 },
  input: { minHeight: 40, borderWidth: 1, borderColor: '#C9D6CE', borderRadius: 5, color: '#1B2F27', paddingHorizontal: 10, paddingVertical: 7, fontSize: 13 },
  twoColumns: { flexDirection: 'row', gap: 9 },
  choiceRow: { flexDirection: 'row', gap: 7 },
  choice: { borderWidth: 1, borderColor: '#C9D6CE', borderRadius: 5, paddingVertical: 8, paddingHorizontal: 10 },
  choiceActive: { backgroundColor: '#147D64', borderColor: '#147D64' },
  choiceLabel: { color: '#344B41', fontSize: 12, fontWeight: '600' },
  choiceLabelActive: { color: '#FFFFFF' },
  primaryButton: { alignSelf: 'flex-start', backgroundColor: '#147D64', borderRadius: 5, paddingVertical: 10, paddingHorizontal: 14, marginTop: 4 },
  primaryText: { color: '#FFFFFF', fontSize: 12, fontWeight: '700' },
  outlineButton: { borderWidth: 1, borderColor: '#147D64', borderRadius: 5, paddingVertical: 7, paddingHorizontal: 9 },
  outlineText: { color: '#147D64', fontSize: 11, fontWeight: '700' },
  recordRow: { minHeight: 52, borderTopWidth: 1, borderTopColor: '#E7ECE8', flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8, paddingVertical: 9 },
  recordMain: { flex: 1 },
  recordTitle: { color: '#17332A', fontSize: 13, fontWeight: '700' },
  muted: { color: '#65776E', fontSize: 11, marginTop: 3 },
  currentBadge: { color: '#147D64', fontSize: 10, fontWeight: '800', letterSpacing: 0.5 },
  empty: { color: '#65776E', fontSize: 12, paddingVertical: 10 },
  help: { color: '#65776E', fontSize: 12, lineHeight: 18, marginBottom: 8 },
  options: { gap: 6, marginTop: 6, marginBottom: 9 },
  option: { borderWidth: 1, borderColor: '#DCE6DF', borderRadius: 5, padding: 9 },
  optionActive: { borderColor: '#147D64', backgroundColor: '#EDF6F1' },
  error: { marginHorizontal: 17, marginTop: 10, color: '#B42318', fontSize: 12 },
  notice: { marginHorizontal: 17, marginTop: 10, color: '#067647', fontSize: 12 },
  loader: { marginTop: 30 },
});
