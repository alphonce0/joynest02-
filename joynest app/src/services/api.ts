import { API_BASE_URL } from '../config';
import { AdminBooking, AdminOverview, AdminUser, AuthSession, Booking, ChatMessage, Conversation, House, HouseDetails, LandlordBooking, LandlordHouse, NotificationItem, User } from '../types';

type TokenGetter = () => string | null;

export class ApiClient {
  constructor(private readonly getToken: TokenGetter) {}

  async login(email: string, password: string): Promise<AuthSession> {
    const response = await this.request<{ token: string; user: User }>('/login.php', {
      method: 'POST',
      body: JSON.stringify({
        email,
        password,
        device_name: 'JoyNest Expo App',
      }),
    });

    return {
      token: response.token,
      user: response.user,
    };
  }

  async logout(): Promise<void> {
    await this.request('/logout.php', {
      method: 'POST',
    });
  }

  async me(): Promise<User> {
    const response = await this.request<{ user: User }>('/me.php');
    return response.user;
  }

  async listHouses(): Promise<House[]> {
    const response = await this.request<{ houses: House[] }>('/houses.php');
    return response.houses;
  }

  async houseDetails(houseId: number): Promise<HouseDetails> {
    return this.request(`/house_details.php?id=${houseId}`);
  }

  async myBookings(): Promise<Booking[]> {
    const response = await this.request<{ bookings: Booking[] }>('/bookings.php');
    return response.bookings;
  }

  async myNotifications(): Promise<NotificationItem[]> {
    const response = await this.request<{ notifications: NotificationItem[] }>('/notifications.php');
    return response.notifications;
  }

  async myLandlordHouses(): Promise<LandlordHouse[]> {
    const response = await this.request<{ houses: LandlordHouse[] }>('/landlord_houses.php');
    return response.houses;
  }

  async myLandlordBookings(): Promise<LandlordBooking[]> {
    const response = await this.request<{ bookings: LandlordBooking[] }>('/landlord_bookings.php');
    return response.bookings;
  }

  async conversations(): Promise<Conversation[]> {
    const response = await this.request<{ conversations: Conversation[] }>('/conversations.php');
    return response.conversations;
  }

  async chat(houseId: number, userId: number): Promise<{ conversation: { house_id: number; partner_id: number; partner_name: string; house_title: string }; messages: ChatMessage[] }> {
    return this.request(`/chat.php?house_id=${houseId}&user_id=${userId}`);
  }

  async sendMessage(input: { house_id: number; user_id: number; message: string }): Promise<void> {
    await this.request('/chat.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  async landlordBookingAction(input: { booking_id: number; action: 'approve' | 'cancel' }): Promise<void> {
    await this.request('/landlord_booking_action.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  async createServiceRequest(input: { booking_id: number; request_type: 'service' | 'problem' | 'other'; subject: string; message: string }): Promise<void> {
    await this.request('/service_requests.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  async respondServiceRequest(input: { booking_id: number; request_id: number; request_status: 'in_progress' | 'resolved' | 'closed'; landlord_response: string }): Promise<void> {
    await this.request('/service_requests.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  async createBooking(input: { house_id?: number; room_id?: number }): Promise<void> {
    await this.request('/bookings.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  async adminOverview(): Promise<AdminOverview> {
    const response = await this.request<{ overview: AdminOverview }>('/admin_overview.php');
    return response.overview;
  }

  async adminUsers(): Promise<{ totals: Record<string, number>; users: AdminUser[] }> {
    return this.request('/admin_users.php');
  }

  async adminUserAction(input: { user_id: number; action: 'promote' | 'delete'; role?: 'tenant' | 'landlord' | 'admin' }): Promise<void> {
    await this.request('/admin_users.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  async adminBookings(): Promise<{ totals: Record<string, number>; bookings: AdminBooking[] }> {
    return this.request('/admin_bookings.php');
  }

  async adminBookingAction(input: { booking_id: number; action: 'approve' | 'cancel' }): Promise<void> {
    await this.request('/admin_bookings.php', {
      method: 'POST',
      body: JSON.stringify(input),
    });
  }

  private async request<T>(path: string, init?: RequestInit): Promise<T> {
    const token = this.getToken();
    const response = await fetch(`${API_BASE_URL}${path}`, {
      ...init,
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(init?.headers ?? {}),
      },
    });

    const payload = await response.json().catch(() => null);

    if (!response.ok || !payload?.success) {
      throw new Error(payload?.message ?? 'Request failed.');
    }

    return payload as T & { success: true };
  }
}
