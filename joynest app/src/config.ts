const fallbackApiBaseUrl = 'http://127.0.0.1/HOUSE_RENTING_SYSTEM/api/v1';

export const API_BASE_URL = (process.env.EXPO_PUBLIC_API_BASE_URL || fallbackApiBaseUrl).replace(/\/+$/, '');
