import { apiRequest } from './client';

export async function registerTeacher(details) {
	return apiRequest('/auth/register', {
		method: 'POST',
		body: details,
	});
}

export async function login(email, password) {
	return apiRequest('/auth/login', {
		method: 'POST',
		body: { email, password },
	});
}

export async function getPendingTeachers(token) {
	return apiRequest('/admin/pending-teachers', { token });
}

export async function getTeacherDashboard(token) {
	return apiRequest('/teacher/dashboard', { token });
}

export async function getAdminTerms(token) {
	return apiRequest('/admin/terms', { token });
}

export async function createAdminTerm(token, term) {
	return apiRequest('/admin/terms', { method: 'POST', token, body: term });
}

export async function setAdminCurrentTerm(token, termId) {
	return apiRequest(`/admin/terms/${termId}/current`, { method: 'POST', token, body: {} });
}

export async function getAdminTeachers(token) {
	return apiRequest('/admin/setup/teachers', { token });
}

export async function getAdminStaff(token) {
	return apiRequest('/admin/setup/staff', { token });
}

export async function createAdminStaff(token, staff) {
	return apiRequest('/admin/setup/staff', { method: 'POST', token, body: staff });
}

export async function linkTeacherStaff(token, teacherId, staffId) {
	return apiRequest(`/admin/setup/teachers/${teacherId}/staff-link`, {
		method: 'POST',
		token,
		body: { staff_id: staffId },
	});
}

export async function getAdminClasses(token) {
	return apiRequest('/admin/setup/classes', { token });
}

export async function createAdminClass(token, classroom) {
	return apiRequest('/admin/setup/classes', { method: 'POST', token, body: classroom });
}

export async function getAdminSubjects(token) {
	return apiRequest('/admin/setup/subjects', { token });
}

export async function createAdminSubject(token, subject) {
	return apiRequest('/admin/setup/subjects', { method: 'POST', token, body: subject });
}

export async function getAdminAllocations(token, termId) {
	return apiRequest(`/admin/setup/terms/${termId}/allocations`, { token });
}

export async function createAdminAllocation(token, termId, allocation) {
	return apiRequest(`/admin/setup/terms/${termId}/allocations`, {
		method: 'POST',
		token,
		body: allocation,
	});
}

export async function reviewTeacher(token, userId, decision) {
	return apiRequest(`/admin/teachers/${userId}/${decision}`, {
		method: 'POST',
		token,
		body: {},
	});
}

export async function logout(token) {
	return apiRequest('/auth/logout', {
		method: 'POST',
		token,
		body: {},
	});
}
