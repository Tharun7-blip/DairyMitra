import { StatusBar } from 'expo-status-bar';
import React from 'react';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import AppNavigator from './src/navigation/AppNavigator';
import { AuthProvider } from './src/services/auth';
import { SyncProvider } from './src/services/sync';

export default function App() {
  return (
    <SafeAreaProvider>
      <AuthProvider>
        <SyncProvider>
          <StatusBar style="light" backgroundColor="#15803d" />
          <AppNavigator />
        </SyncProvider>
      </AuthProvider>
    </SafeAreaProvider>
  );
}
