const CURRENT_USER_KEY = 'noternal-current-user-data';
const OTP_KEY = 'noternal-reset-otp';

const API_BASE = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/$/, '');

export const normalizeEmail = (email = '') => email.trim().toLowerCase();

export const cleanDisplayName = (name = '') =>
  name.replace(/[^a-zA-Z\s]/g, '').replace(/\s+/g, ' ').trimStart();

const readJson = (key, fallback) => {
  try {
    return JSON.parse(localStorage.getItem(key) || 'null') ?? fallback;
  } catch {
    return fallback;
  }
};

const writeJson = (key, value) => {
  localStorage.setItem(key, JSON.stringify(value));
};

export const apiRequest = async (path, options = {}) => {
  const headers = new Headers(options.headers || {});
  const hasBody = options.body !== undefined && !(options.body instanceof FormData);

  if (hasBody && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  const response = await fetch(`${API_BASE}${path}`, {
    credentials: 'include',
    ...options,
    headers,
    body: hasBody && typeof options.body !== 'string'
      ? JSON.stringify(options.body)
      : options.body,
  });

  const text = await response.text();
  const payload = text ? JSON.parse(text) : null;

  if (!response.ok) {
    throw new Error(payload?.error || payload?.message || 'Request failed.');
  }

  return payload;
};

const cacheCurrentUser = (user) => {
  if (user) writeJson(CURRENT_USER_KEY, user);
  return user;
};

export const getCurrentUser = () => readJson(CURRENT_USER_KEY, null);

export const getCurrentUserEmail = () => normalizeEmail(getCurrentUser()?.email || '');

export const setCurrentUser = (userOrEmail) => {
  if (typeof userOrEmail === 'string') {
    writeJson(CURRENT_USER_KEY, { email: normalizeEmail(userOrEmail) });
    return;
  }

  cacheCurrentUser(userOrEmail);
};

export const clearCurrentUser = () => {
  localStorage.removeItem(CURRENT_USER_KEY);
};

export const fetchCurrentUser = async () => cacheCurrentUser(await apiRequest('/auth/me'));

export const activateAccount = async (token) => apiRequest(`/auth/activate?token=${encodeURIComponent(token)}`);

export const resendActivationEmail = async (email) => apiRequest('/auth/resend-activation', {
  method: 'POST',
  body: { email: normalizeEmail(email) },
});

export const loginUser = async (email, password) =>
  cacheCurrentUser(await apiRequest('/auth/login', {
    method: 'POST',
    body: { email: normalizeEmail(email), password },
  }));

export const registerUser = async ({ email, displayName, password, confirmPassword }) =>
  cacheCurrentUser(await apiRequest('/auth/register', {
    method: 'POST',
    body: {
      email: normalizeEmail(email),
      displayName: cleanDisplayName(displayName).trim(),
      password,
      confirmPassword,
    },
  }));

export const logoutUser = async () => {
  try {
    await apiRequest('/auth/logout', { method: 'POST' });
  } finally {
    clearCurrentUser();
  }
};

export const findUser = async (email) => {
  try {
    return await apiRequest(`/users/lookup?email=${encodeURIComponent(normalizeEmail(email))}`);
  } catch {
    return null;
  }
};

export const updateCurrentUser = async (updates) =>
  cacheCurrentUser(await apiRequest('/user/profile', {
    method: 'PUT',
    body: updates,
  }));

export const getAllNotes = () => apiRequest('/notes');

export const getNotesForUser = () => getAllNotes();

export const createNote = (note) => apiRequest('/notes', {
  method: 'POST',
  body: note,
});

export const updateNoteApi = (id, updates) => apiRequest(`/notes/${id}`, {
  method: 'PUT',
  body: updates,
});

export const deleteNoteApi = (id) => apiRequest(`/notes/${id}`, {
  method: 'DELETE',
});

export const lockNoteApi = (id, password, confirmPassword) => apiRequest(`/notes/${id}/lock`, {
  method: 'POST',
  body: { password, confirmPassword },
});

export const unlockNoteApi = (id, password) => apiRequest(`/notes/${id}/unlock`, {
  method: 'POST',
  body: { password },
});

export const shareNoteApi = (id, email, permission = 'read') => apiRequest(`/notes/${id}/shares`, {
  method: 'POST',
  body: { email: normalizeEmail(email), permission },
});

export const getLabelsForUser = async () => {
  const labels = await apiRequest('/labels');
  return labels.map(label => label.name);
};

export const getLabelRecords = () => apiRequest('/labels');

export const createLabelApi = (name) => apiRequest('/labels', {
  method: 'POST',
  body: { name },
});

export const renameLabelApi = (id, name) => apiRequest(`/labels/${id}`, {
  method: 'PUT',
  body: { name },
});

export const deleteLabelApi = (id) => apiRequest(`/labels/${id}`, {
  method: 'DELETE',
});

export const createResetOtp = async (email) => {
  const normalizedEmail = normalizeEmail(email);
  const payload = await apiRequest('/auth/forgot-password', {
    method: 'POST',
    body: { email: normalizedEmail },
  });
  writeJson(OTP_KEY, { ...payload, email: normalizedEmail });
  return payload.code;
};

export const verifyResetOtp = (email, otp) => apiRequest('/auth/verify-reset-otp', {
  method: 'POST',
  body: { email: normalizeEmail(email), otp },
});

export const resetPassword = (email, otp, password, confirmPassword) => apiRequest('/auth/reset-password', {
  method: 'POST',
  body: { email: normalizeEmail(email), otp, password, confirmPassword },
});

export const changePassword = (currentPassword, newPassword, confirmPassword) => apiRequest('/auth/change-password', {
  method: 'POST',
  body: { currentPassword, newPassword, confirmPassword },
});

export const getResetOtp = () => readJson(OTP_KEY, null);

export const clearResetOtp = () => {
  localStorage.removeItem(OTP_KEY);
};

export const saveAllNotes = () => {};
export const saveNotesForUser = () => {};
export const saveLabelsForUser = () => {};
export const hydrateNotesWithImages = async (notes) => notes;
export const persistInlineNoteImages = async (notes) => notes;
export const makeNoteImageKey = (noteId) => `note-image-${noteId}-${Date.now()}`;
export const saveNoteImage = async () => true;
export const getNoteImage = async () => null;
