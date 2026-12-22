import React, { createContext, useContext, useState, useCallback } from 'react';
import api from '../services/api';

const SipPhoneContext = createContext(null);

export function SipPhoneProvider({ children }) {
  const [sipStatus, setSipStatus] = useState('disconnected');
  const [callState, setCallState] = useState('idle');
  const [currentNumber, setCurrentNumber] = useState('');
  const [callDuration, setCallDuration] = useState(0);
  const [isMuted, setIsMuted] = useState(false);
  const [incomingCall] = useState(null);
  const [lastError, setLastError] = useState('');

  const dial = useCallback(async (phoneNumber, extension = null) => {
    const cleaned = String(phoneNumber || '').trim();
    if (!cleaned) return { success: false, message: 'Enter a valid phone number.' };
    setCurrentNumber(cleaned);
    setCallState('calling');
    setLastError('');
    try {
      const res = await api.post('/call-center/originate', {
        phone: cleaned,
        extension: extension || undefined,
      });
      setCallState('idle');
      return { success: res.data?.status === 'success', message: res.data?.message || 'Call initiated.' };
    } catch (err) {
      const msg = err?.response?.data?.message || err.message || 'Failed to originate call.';
      setLastError(msg);
      setCallState('idle');
      return { success: false, message: msg };
    }
  }, []);

  const hangup = useCallback(() => {
    setCallState('idle');
    setCallDuration(0);
    setCurrentNumber('');
  }, []);

  const toggleMute = useCallback(() => setIsMuted((m) => !m), []);
  const sendDtmf = useCallback(() => {}, []);
  const answer = useCallback(() => {}, []);
  const reject = useCallback(() => {}, []);
  const connect = useCallback(() => setSipStatus('ready'), []);
  const disconnect = useCallback(() => setSipStatus('disconnected'), []);

  return (
    <SipPhoneContext.Provider
      value={{
        sipStatus,
        callState,
        currentNumber,
        callDuration,
        isMuted,
        incomingCall,
        lastError,
        dial,
        hangup,
        toggleMute,
        sendDtmf,
        answer,
        reject,
        connect,
        disconnect,
        isRegistered: sipStatus === 'ready',
      }}
    >
      {children}
    </SipPhoneContext.Provider>
  );
}

export function useSipPhone() {
  const ctx = useContext(SipPhoneContext);
  if (!ctx) {
    return {
      sipStatus: 'disconnected',
      callState: 'idle',
      currentNumber: '',
      callDuration: 0,
      isMuted: false,
      incomingCall: null,
      lastError: '',
      dial: async () => ({ success: false, message: 'Dialer unavailable.' }),
      hangup: () => {},
      toggleMute: () => {},
      sendDtmf: () => {},
      answer: () => {},
      reject: () => {},
      connect: () => {},
      disconnect: () => {},
      isRegistered: false,
    };
  }
  return ctx;
}
