import React, { useState } from 'react';
import Login from './app/auth/login';
import Register from './app/auth/register';
import AdminReviewScreen from './src/components/AdminReviewScreen';
import AdminSetupScreen from './src/components/AdminSetupScreen';
import TeacherDashboardScreen from './src/components/TeacherDashboardScreen';
import { AuthProvider, useAuth } from './src/contexts/AuthContext';

function Portal() {
  const { user, signOut } = useAuth();
  const [showRegistration, setShowRegistration] = useState(false);
  const [showSchoolSetup, setShowSchoolSetup] = useState(false);

  if (!user) {
    return showRegistration
      ? <Register onShowLogin={() => setShowRegistration(false)} />
      : <Login onShowRegister={() => setShowRegistration(true)} />;
  }

  if (user.role === 'Administrator') {
    return showSchoolSetup
      ? <AdminSetupScreen onBack={() => setShowSchoolSetup(false)} />
      : <AdminReviewScreen onOpenSetup={() => setShowSchoolSetup(true)} />;
  }

  return <TeacherDashboardScreen />;
}

export default function App() {
  return (
    <AuthProvider>
      <Portal />
    </AuthProvider>
  );
}

