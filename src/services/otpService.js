import apiClient from './apiClient';

export const otpService = {
  async sendRegistrationOtp({ email }) {
    const response = await apiClient.post('/auth/register/otp/send', { email }, { skipAuthInvalidEvent: true });
    return response?.data ?? response;
  },

  async verifyRegistrationOtp({ email, code }) {
    const response = await apiClient.post('/auth/register/otp/verify', { email, code }, { skipAuthInvalidEvent: true });
    return response?.data ?? response;
  },

  async sendOtp({ email, purpose }) {
    const response = await apiClient.post('/otp/send', { email, purpose });
    return response?.data ?? response;
  },

  async verifyOtp({ email, purpose, code }) {
    const response = await apiClient.post('/otp/verify', { email, purpose, code });
    return response?.data ?? response;
  },
};

export default otpService;
