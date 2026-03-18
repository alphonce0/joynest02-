export type User = {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  user_type: 'tenant' | 'landlord' | 'admin' | string;
  subscription_status?: string | null;
};

export type AuthSession = {
  token: string;
  user: User;
};

export type House = {
  id: number;
  title: string;
  location: string;
  owner_id: number;
  rental_type: string;
  status_name: string;
  price: number;
  description: string;
  duration_type?: string | null;
  room_count: number;
  available_room_count: number;
  image_url?: string | null;
};

export type Room = {
  id: number;
  house_id: number;
  room_name: string;
  price: number;
  status_name: string;
};

export type HouseDetails = {
  house: House & {
    owner_name?: string;
    owner_phone?: string | null;
  };
  images: string[];
  rooms: Room[];
};

export type ServiceRequest = {
  id: number;
  request_type: string;
  subject: string;
  message?: string;
  status: string;
  landlord_response?: string | null;
  created_at: string;
  updated_at?: string | null;
};

export type Booking = {
  id: number;
  house_id: number;
  room_id?: number | null;
  status: string;
  start_date?: string | null;
  end_date?: string | null;
  created_at: string;
  contract_file?: string | null;
  contract_signed: boolean;
  contract_status?: string | null;
  contract_termination_reason?: string | null;
  tenant_notes?: string | null;
  title: string;
  location: string;
  owner_id: number;
  price: number;
  room_name?: string | null;
  image_url?: string | null;
  service_requests: ServiceRequest[];
};

export type NotificationItem = {
  id: number;
  type: string;
  reference_id?: string | null;
  message: string;
  is_read: boolean;
  created_at: string;
};

export type Conversation = {
  id: number;
  house_id: number;
  partner_id: number;
  partner_name: string;
  house_title: string;
  message: string;
  sent_at: string;
  unread_count: number;
};

export type ChatMessage = {
  id: number;
  sender_id: number;
  receiver_id: number;
  sender_name: string;
  message: string;
  sent_at: string;
  is_read: boolean;
};

export type LandlordHouse = {
  id: number;
  title: string;
  location: string;
  created_at: string;
  updated_at?: string | null;
  rental_type: string;
  status_name: string;
  price: number;
  duration_type?: string | null;
  image_url?: string | null;
  total_bookings: number;
  pending_bookings: number;
  total_tenants: number;
  room_count: number;
  available_room_count: number;
};

export type LandlordBooking = {
  booking_id: number;
  house_id: number;
  room_id?: number | null;
  tenant_id: number;
  start_date?: string | null;
  end_date?: string | null;
  booking_status: string;
  contract_file?: string | null;
  contract_signed: boolean;
  contract_status?: string | null;
  contract_termination_reason?: string | null;
  contract_terminated_at?: string | null;
  tenant_notes?: string | null;
  created_at: string;
  tenant_name: string;
  tenant_email: string;
  tenant_phone?: string | null;
  house_title: string;
  house_location: string;
  room_name?: string | null;
  house_price: number;
  image_url?: string | null;
  service_requests: ServiceRequest[];
};

export type AdminOverview = {
  pending_landlords: number;
  total_users: number;
  total_houses: number;
  total_bookings: number;
  pending_bookings: number;
  support_inbox: number;
  recent_users: Array<{
    id: number;
    name: string;
    email: string;
    user_type: string;
    created_at: string;
  }>;
  recent_houses: Array<{
    id: number;
    title: string;
    location: string;
    owner_name: string;
    status_name: string;
    created_at: string;
  }>;
  recent_bookings: Array<{
    id: number;
    status: string;
    start_date?: string | null;
    end_date?: string | null;
    created_at: string;
    tenant_name: string;
    house_title: string;
    house_location: string;
  }>;
};

export type AdminUser = {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  user_type: string;
  created_at: string;
};

export type AdminBooking = {
  id: number;
  status: string;
  start_date?: string | null;
  end_date?: string | null;
  created_at: string;
  tenant_name: string;
  tenant_phone?: string | null;
  house_id: number;
  house_title: string;
  location: string;
  price: number;
  room_name?: string | null;
  image_url?: string | null;
};

export type TabKey = 'houses' | 'bookings' | 'landlord' | 'admin' | 'messages' | 'notifications' | 'profile';
