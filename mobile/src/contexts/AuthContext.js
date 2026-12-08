import React, { createContext, useContext, useState } from 'react';
import * as authApi from '../api/auth';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [session, setSession] = useState(null);

  const signIn = async (email, password) => {
    const response = await authApi.login(email, password);
    setSession(response.data);
    return response.data.user;
  };

  const signUp = async (details) => {
    const response = await authApi.registerTeacher(details);
    return response.data;
  };

  const signOut = async () => {
    if (session?.token) {
      await authApi.logout(session.token);
    }
    setSession(null);
  };

  const value = {
    user: session?.user ?? null,
    token: session?.token ?? null,
    signIn,
    signUp,
    signOut,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within AuthProvider.');
  }
  return context;
}