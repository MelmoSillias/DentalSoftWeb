export function formatWhen(value, { withTime = true } = {}) {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const day = new Date(date);
    day.setHours(0, 0, 0, 0);
    const diff = Math.round((day.getTime() - today.getTime()) / 86400000);
    const sameYear = date.getFullYear() === today.getFullYear();
    const dayLabel =
        diff === 0
            ? "Aujourd'hui"
            : diff === 1
              ? 'Demain'
              : diff === -1
                ? 'Hier'
                : date.toLocaleDateString('fr-FR', {
                      day: 'numeric',
                      month: 'short',
                      year: sameYear ? undefined : 'numeric',
                  });

    if (!withTime) return dayLabel;
    const clock = date.toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
    });
    return `${dayLabel} · ${clock}`;
}

export function formatMoney(value) {
    const amount = Number(value);
    const safe = Number.isFinite(amount) ? amount : 0;
    return `${safe.toLocaleString('fr-FR', { maximumFractionDigits: 0 })} FCFA`;
}
