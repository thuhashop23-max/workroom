import React, { createContext, useContext, useState, useCallback, useEffect, useRef } from 'react';
import api from '../services/api';

const SipPhoneContext = createContext(null);

const DEFAULT_CREDENTIALS = {
  extension: '101',
  password: '',
  domain: 'epbx.bd',
  server: '103.15.140.151',
  port: '5060',
  webDialerUrl: '',
  trunkNumber: '',
};

export function SipPhoneProvider({ children }) {
  const [sipStatus, setSipStatus] = useState('disconnected');
  const [statusMessage, setStatusMessage] = useState('Ready for server-originated ePBX calls');
  const [credentials, setCredentials] = useState(DEFAULT_CREDENTIALS);
  const [activeSession] = useState(null);
  const [callState, setCallState] = useState('idle');
  const [callDirection, setCallDirection] = useState('outbound');
  const [callNumber, setCallNumber] = useState('');
  const [callDuration, setCallDuration] = useState(0);
  const [isMuted, setIsMuted] = useState(false);
  const [incomingCall] = useState(null);
  const [customerInfo, setCustomerInfo] = useState(null);
  const timerRef = useRef(null);

  const loadSettings = useCallback(async () => {
    const token = localStorage.getItem('nexcall_token');
    if (!token) {
      setSipStatus('disconnected');
      setStatusMessage('Sign in to load ePBX settings');
      return;
    }

    try {
      setSipStatus('connecting');
      setStatusMessage('Loading ePBX settings...');
      const res = await api.get('/call-center/settings');
      const data = res.data?.data || {};

      const ext = String(data.default_extension || '101').replace('_webrtc', '');
      setCredentials({
        extension: ext,
        password: data.extension_password || '',
        domain: data.sip_server || 'epbx.bd',
        server: data.sip_server || '103.15.140.151',
        port: String(data.sip_port || '5060'),
        webDialerUrl: data.web_dialer_url || '',
        trunkNumber: data.trunk_number || '',
      });

      if (data.is_enabled && data.api_token_configured) {
        setSipStatus('registered');
        setStatusMessage(`Connected (Ext ${ext})`);
      } else if (data.is_enabled) {
        setSipStatus('registered');
        setStatusMessage(`Ready — Demo/Click-to-Call (Ext ${ext})`);
      } else {
        setSipStatus('disconnected');
        setStatusMessage('Enable ePBX in Call Config to activate live calls');
      }
    } catch {
      setSipStatus('disconnected');
      setStatusMessage('ePBX settings unavailable');
    }
  }, []);

  useEffect(() => {
    loadSettings();
    return () => {
      if (timerRef.current) clearInterval(timerRef.current);
    };
  }, [loadSettings]);

  const stopTimer = useCallback(() => {
    if (timerRef.current) {
      clearInterval(timerRef.current);
      timerRef.current = null;
    }
  }, []);

  const serverOriginateCall = useCallback(
    async (phoneNumber, extOverride = null) => {
      const cleaned = String(phoneNumber || '').replace(/[^\d+]/g, '').trim();
      if (!cleaned) {
        return { success: false, message: 'Enter a valid phone number.' };
      }

      setCallNumber(cleaned);
      setCallDirection('outbound');
      setCallState('calling');
      setCallDuration(0);
      setCustomerInfo(null);

      try {
        const res = await api.post('/call-center/originate', {
          phone: cleaned,
          extension: extOverride || credentials.extension || '101',
        });

        setCallState('idle');
        stopTimer();
        return {
          success: res.data?.status === 'success',
          message: res.data?.message || `Call initiated to ${cleaned}.`,
          data: res.data?.data,
        };
      } catch (err) {
        setCallState('idle');
        stopTimer();
        return {
          success: false,
          message: err?.response?.data?.message || err.message || 'Failed to originate call.',
        };
      }
    },
    [credentials.extension, stopTimer]
  );

  const makeCall = serverOriginateCall;

  const hangupCall = useCallback(() => {
    stopTimer();
    setCallState('idle');
    setCallDuration(0);
    setCallNumber('');
    setCustomerInfo(null);
  }, [stopTimer]);

  const answerCall = useCallback(() => {}, []);
  const rejectCall = useCallback(() => {}, []);
  const toggleMute = useCallback(() => setIsMuted((m) => !m), []);
  const sendDTMF = useCallback(() => {}, []);
  const reconnect = useCallback(() => loadSettings(), [loadSettings]);

  const testSpeakerSound = useCallback(() => {
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(523.25, ctx.currentTime);
      osc.frequency.setValueAtTime(659.25, ctx.currentTime + 0.15);
      gain.gain.setValueAtTime(0.08, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.42);
    } catch {
      // Ignore autoplay/audio restriction errors
    }
  }, []);

  return (
    <SipPhoneContext.Provider
      value={{
        sipStatus,
        statusMessage,
        credentials,
        activeSession,
        callState,
        callDirection,
        callNumber,
        callDuration,
        isMuted,
        incomingCall,
        customerInfo,
        makeCall,
        serverOriginateCall,
        answerCall,
        rejectCall,
        hangupCall,
        toggleMute,
        sendDTMF,
        reconnect,
        testSpeakerSound,
        // Backward-compat aliases
        dial: makeCall,
        hangup: hangupCall,
        sendDtmf: sendDTMF,
        currentNumber: callNumber,
        isRegistered: sipStatus === 'registered',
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
      statusMessage: 'Dialer unavailable',
      credentials: DEFAULT_CREDENTIALS,
      activeSession: null,
      callState: 'idle',
      callDirection: 'outbound',
      callNumber: '',
      callDuration: 0,
      isMuted: false,
      incomingCall: null,
      customerInfo: null,
      makeCall: async () => ({ success: false, message: 'Dialer unavailable.' }),
      serverOriginateCall: async () => ({ success: false, message: 'Dialer unavailable.' }),
      answerCall: () => {},
      rejectCall: () => {},
      hangupCall: () => {},
      toggleMute: () => {},
      sendDTMF: () => {},
      reconnect: () => {},
      testSpeakerSound: () => {},
      isRegistered: false,
    };
  }
  return ctx;
}
