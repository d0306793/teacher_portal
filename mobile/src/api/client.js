// src/api/client.js
import { Platform } from 'react-native';

const API_BASE_URL = Platform.OS === 'web'
  ? 'http://localhost/teacher_portal/api'
  : 'http://192.168.5.233/teacher_portal/api';

export async function apiRequest(endpoint, options = {}) {
  const url = `${API_BASE_URL}${endpoint}`;

  const headers = {

    'Content-Type': 'application/json',
    Accept: 'application/json',
    ...options.headers,
  };

  // Attach token if available
  const token = options.token;
  if (token) {
    headers['Authorization'] = `Bearer ${token}`;
  }

  const config = {
    method: options.method || 'GET',
    headers,
    ...(options.body && { body: JSON.stringify(options.body) }),
  };

  try {
    const response = await fetch(url, config);
    const data = await response.json();

    // Consistent backend shape: { success, message, data }
    if (!response.ok || data.success === false) {
      throw new Error(data.message || 'Request failed');
    }

    return data;
  } catch (error) {
    // Network / parse errors
    throw new Error(error.message || 'Network error. Please try again.');
  }
}