export type AnalyticsEventName =
    | 'wa_click_psb'
    | 'wa_click_donasi'
    | 'donation_web_click'
    | 'brochure_download'
    | 'video_play'
    | 'post_share_wa';

export function useAnalytics() {
    const trackEvent = (eventName: AnalyticsEventName, targetType?: string, targetId?: number | null) => {
        if (typeof window === 'undefined' || typeof document === 'undefined') {
            return;
        }

        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';

        void fetch('/analytics/track', {
            method: 'POST',
            keepalive: true,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                Accept: 'application/json',
            },
            body: JSON.stringify({
                event_name: eventName,
                target_type: targetType ?? null,
                target_id: targetId ?? null,
                page_path: window.location.pathname,
            }),
        }).catch(() => {
            // Silently ignore analytics network failures so user navigation is never interrupted.
        });
    };

    return { trackEvent };
}
