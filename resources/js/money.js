// Costs are fractions of a cent, so show up to 6 decimals; the exact stored value goes in a tooltip.
export function usd(value) {
    if (value === null || value === undefined) return '—';
    const n = Number(value);
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: n !== 0 && Math.abs(n) < 0.01 ? 6 : 4 });
}
