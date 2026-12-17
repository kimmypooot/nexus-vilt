// Documents Tracking statuses → kit Badge tones. The word is always shown, so colour is never the only signal.
export const statusTone = { open: 'info', in_progress: 'warning', completed: 'success', closed: 'neutral', overdue: 'danger' };
export const statusLabel = { open: 'Open', in_progress: 'In progress', completed: 'Completed', closed: 'Closed', overdue: 'Overdue' };
export const isTerminal = (status) => status === 'completed' || status === 'closed';
