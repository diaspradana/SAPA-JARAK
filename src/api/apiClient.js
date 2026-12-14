const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/+$/, '');
const TOKEN_KEY = 'sapa_jarak_access_token_v1';

let unauthorizedHandler = null;

export class ApiError extends Error {
  constructor(message, { status = 0, fieldErrors = {}, retryAfter = null } = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.fieldErrors = fieldErrors;
    this.retryAfter = retryAfter;
  }
}

function getStoredToken() {
  try {
    return sessionStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

function setStoredToken(token) {
  try {
    if (token) sessionStorage.setItem(TOKEN_KEY, token);
    else sessionStorage.removeItem(TOKEN_KEY);
  } catch {
    if (token) throw new Error('Penyimpanan sesi browser tidak tersedia.');
  }
}

function normalizeFieldErrors(errors) {
  if (!errors || typeof errors !== 'object') return {};
  return Object.fromEntries(
    Object.entries(errors).map(([field, messages]) => [
      field,
      Array.isArray(messages) ? messages.map(String) : [String(messages)]
    ])
  );
}

function retryAfterMessage(header) {
  if (!header) return 'Terlalu banyak percobaan, coba lagi nanti.';
  const parsedSeconds = Number(header);
  const seconds = Number.isFinite(parsedSeconds)
    ? parsedSeconds
    : Math.ceil((Date.parse(header) - Date.now()) / 1000);
  if (!Number.isFinite(seconds) || seconds <= 0) {
    return 'Terlalu banyak percobaan, coba lagi nanti.';
  }
  return `Terlalu banyak percobaan, coba lagi nanti (${seconds} detik).`;
}

function uploadWithProgress(url, method, body, headers, onUploadProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open(method || 'POST', url);
    Object.entries(headers).forEach(([name, value]) => xhr.setRequestHeader(name, value));
    xhr.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable) {
        onUploadProgress(Math.round((event.loaded / event.total) * 100));
      }
    });
    xhr.addEventListener('load', () => {
      if (xhr.status >= 200 && xhr.status < 300) onUploadProgress(100);
      const responseText = xhr.responseText;
      resolve({
        status: xhr.status,
        ok: xhr.status >= 200 && xhr.status < 300,
        headers: { get: (name) => xhr.getResponseHeader(name) },
        json: async () => JSON.parse(responseText)
      });
    });
    xhr.addEventListener('error', () => reject(new Error('Network request failed.')));
    xhr.addEventListener('abort', () => reject(new Error('Upload dibatalkan.')));
    xhr.send(body);
  });
}

async function request(path, options = {}) {
  const { auth, onUploadProgress, ...fetchOptions } = options;
  const token = auth === false ? null : getStoredToken();
  const headers = {
    Accept: 'application/json',
    ...(options.headers || {})
  };
  const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData;

  if (options.body !== undefined && !isFormData) {
    headers['Content-Type'] = 'application/json';
  }
  if (token) headers.Authorization = `Bearer ${token}`;

  let response;
  try {
    const url = `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
    if (isFormData && typeof onUploadProgress === 'function') {
      response = await uploadWithProgress(url, fetchOptions.method, fetchOptions.body, headers, onUploadProgress);
    } else {
      response = await fetch(url, {
        ...fetchOptions,
        headers,
        body: fetchOptions.body === undefined
          ? undefined
          : (isFormData ? fetchOptions.body : JSON.stringify(fetchOptions.body))
      });
    }
  } catch {
    throw new ApiError('Server tidak dapat dihubungi. Periksa koneksi lalu coba kembali.');
  }

  let payload = {};
  try {
    payload = await response.json();
  } catch {
    if (response.ok) {
      throw new ApiError('Respons server tidak dapat dibaca.', { status: response.status });
    }
  }

  const hadSession = Boolean(token || getStoredToken());
  if (response.status === 401 && hadSession && unauthorizedHandler) {
    unauthorizedHandler();
  }

  if (!response.ok || payload.success === false) {
    if (response.status === 429) {
      const retryAfter = response.headers.get('Retry-After');
      throw new ApiError(retryAfterMessage(retryAfter), {
        status: response.status,
        retryAfter
      });
    }

    if (response.status === 501 || response.status >= 500) {
      throw new ApiError('Layanan belum dapat memproses permintaan. Silakan coba kembali nanti.', {
        status: response.status
      });
    }

    const fieldErrors = normalizeFieldErrors(payload.errors);
    const message = response.status === 403
      ? 'Anda tidak memiliki izin untuk melakukan tindakan ini.'
      : response.status === 401
        ? hadSession
          ? 'Sesi berakhir, silakan masuk kembali'
          : 'Identitas atau kata sandi tidak sesuai.'
        : response.status === 422
        ? (payload.message || 'Periksa kembali isian Anda.')
          : (payload.message || 'Permintaan tidak dapat diproses.');

    throw new ApiError(message, { status: response.status, fieldErrors });
  }

  return payload;
}

async function requestBlob(path, options = {}) {
  const { auth, ...fetchOptions } = options;
  const token = auth === false ? null : getStoredToken();
  const headers = {
    Accept: 'application/octet-stream',
    ...(options.headers || {})
  };
  if (token) headers.Authorization = `Bearer ${token}`;

  let response;
  try {
    const url = `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
    response = await fetch(url, { ...fetchOptions, headers });
  } catch {
    throw new ApiError('Server tidak dapat dihubungi. Periksa koneksi lalu coba kembali.');
  }

  const hadSession = Boolean(token || getStoredToken());
  if (response.status === 401 && hadSession && unauthorizedHandler) {
    unauthorizedHandler();
  }

  if (!response.ok) {
    let payload = {};
    try {
      payload = await response.json();
    } catch {
      payload = {};
    }

    if (response.status === 429) {
      const retryAfter = response.headers.get('Retry-After');
      throw new ApiError(retryAfterMessage(retryAfter), {
        status: response.status,
        retryAfter
      });
    }
    if (response.status === 501 || response.status >= 500) {
      throw new ApiError('Layanan belum dapat memproses permintaan. Silakan coba kembali nanti.', {
        status: response.status
      });
    }

    const message = response.status === 403
      ? 'Anda tidak memiliki izin untuk membuka dokumen ini.'
      : response.status === 401
        ? hadSession
          ? 'Sesi berakhir, silakan masuk kembali'
          : 'Autentikasi diperlukan.'
        : payload.message || 'Dokumen tidak dapat dibuka.';
    throw new ApiError(message, { status: response.status });
  }

  return {
    blob: await response.blob(),
    contentType: response.headers.get('Content-Type') || 'application/octet-stream'
  };
}

export const apiClient = {
  getToken: getStoredToken,
  setToken: setStoredToken,
  clearToken: () => setStoredToken(null),
  setUnauthorizedHandler(handler) {
    unauthorizedHandler = handler;
  },
  request,
  getBlob(path, options = {}) {
    return requestBlob(path, { ...options, method: 'GET' });
  },
  get(path, options = {}) {
    return request(path, { ...options, method: 'GET' });
  },
  post(path, body, options = {}) {
    return request(path, { ...options, method: 'POST', body });
  },
  put(path, body, options = {}) {
    return request(path, { ...options, method: 'PUT', body });
  },
  delete(path, options = {}) {
    return request(path, { ...options, method: 'DELETE' });
  }
};
