// Navigation context is not acquisition attribution. GA4 owns campaign fields
// from the landing URL; internal buttons must never override them.
export function normalizeAnalyticsContext(params = {}) {
    const { source, medium, campaign, campaign_source, campaign_medium, campaign_name, ...context } = params
    return {
        ...context,
        ...(context.ui_source || source ? { ui_source: context.ui_source || source } : {}),
    }
}

export function validPurchaseContext(context, now = Date.now()) {
    return context && ['stripe', 'revenuecat'].includes(context.provider)
        && Number.isFinite(context.started_at)
        && context.started_at <= now + 60000 && context.started_at >= now - 86400000
}

export function validConfirmedPurchase(purchase) {
    return purchase && /^[a-f0-9]{64}$/.test(purchase.transaction_id)
        && ['stripe', 'revenuecat'].includes(purchase.provider)
        && Number.isFinite(purchase.value) && purchase.value > 0
        && /^[A-Z]{3}$/.test(purchase.currency)
}
