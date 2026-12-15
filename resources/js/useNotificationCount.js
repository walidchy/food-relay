import { useCallback, useEffect, useRef, useState } from 'react';
import { relayRequest } from './relay-data';

export default function useNotificationCount() {
  const [count, setCount] = useState(null);
  const request = useRef(null);

  const refresh = useCallback(async () => {
    request.current?.abort();
    if (document.hidden) return;
    const controller = new AbortController();
    request.current = controller;
    try {
      const result = await relayRequest('/api/notifications/unread', { signal: controller.signal });
      if (!controller.signal.aborted) setCount(result.unread_count);
    } catch {
      // Keep the last count if a background refresh fails.
    }
  }, []);

  useEffect(() => {
    const initial = window.setTimeout(refresh, 0);
    const timer = window.setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
    return () => {
      request.current?.abort();
      window.clearTimeout(initial);
      window.clearInterval(timer);
      document.removeEventListener('visibilitychange', refresh);
    };
  }, [refresh]);

  const apply = useCallback((next) => {
    request.current?.abort();
    setCount(next);
  }, []);

  return { count, apply };
}
