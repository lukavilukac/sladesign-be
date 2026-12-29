export const number = value => Number(value).toLocaleString('sr-RS');

const inSerbia = options => {
    const format = new Intl.DateTimeFormat('sr-Latn-RS', { timeZone: 'Europe/Belgrade', ...options });
    return time => time ? format.format(new Date(time)) : '';
};
export const formatTime = inSerbia({ day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
export const formatDay = inSerbia({ day: 'numeric', month: 'numeric', year: 'numeric' });

export const formatMonth = month => `${Number(month.slice(5, 7))}/${month.slice(0, 4)}`;
