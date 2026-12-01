import { isNativeApp } from './isNativeApp'
import { sanitizeAnalyticsLocation } from './analyticsUrl'

export async function initializeWebVitals(component) {
    if (isNativeApp()) return
    const screen = /^[A-Za-z0-9/_-]+$/.test(component || '') ? component : 'other'
    const location = sanitizeAnalyticsLocation(window.location.href)
    const { onCLS, onINP, onLCP } = await import('web-vitals')
    const report = metric => {
        try {
            if (isNativeApp() || localStorage.getItem('hml_cookie_consent_v1') !== 'accepted') return
            window.gtag?.('event', 'web_vital', {
                metric_name: metric.name,
                metric_value: Math.round(metric.value * 1000) / 1000,
                metric_rating: metric.rating,
                navigation_type: metric.navigationType,
                screen,
                page_location: location,
                client_type: 'web',
                send_to: window.HML_GA_ID,
                non_interaction: true,
            })
        } catch {}
    }
    onCLS(report)
    onINP(report)
    onLCP(report)
}
