export type Role = 'customer' | 'admin'

export interface User {
  id: number
  name: string
  email: string
  phone: string | null
  role: Role
  has_password: boolean
  email_verified_at: string | null
  created_at: string
}

export interface AuthResponse {
  data: User
  token: string
}

export interface ApiErrorPayload {
  message: string
  errors?: Record<string, string[]>
}

export interface Category {
  id: number
  name: string
  slug: string
  parent_id: number | null
  children: Category[]
}

export interface BookDetail {
  isbn: string | null
  author: string | null
  publisher: string | null
  year: number | null
  pages: number | null
  language: string | null
}

export type ProductType = 'book' | 'other' | 'ebook' | 'bundle'

export interface Product {
  id: number
  name: string
  slug: string
  type: ProductType
  price: number
  weight_gram: number
  stock: number
  status: string
  images: string[]
  description: string | null
  category: Category | null
  book_detail: BookDetail | null
  digital_file: string | null
  bundle_physical_id: number | null
  rating_avg: number
  rating_count: number
  discount_percent: number
  sale_price: number
  sold_count: number
  created_at: string
}

export interface CartItem {
  id: number
  product_id: number
  qty: number
  subtotal: number
  product: Product
}

export interface Cart {
  id: number
  items: CartItem[]
  subtotal: number
  total_items: number
}

export interface Address {
  id: number
  recipient: string
  phone: string
  province: string
  city: string
  district: string
  postal_code: string
  detail: string
  is_default: boolean
}

export type OrderStatus =
  | 'PENDING_PAYMENT'
  | 'PAID'
  | 'PROCESSING'
  | 'SHIPPED'
  | 'DELIVERED'
  | 'CANCELLED'
  | 'EXPIRED'
  | 'COD_PENDING'
  | 'COD_COMPLETED'
  | 'COD_RETURNED'

export type PaymentMethodType = 'online' | 'cod'

export type PaymentGateway = 'ipaymu' | 'komerce'

export interface PaymentChannelOption {
  payment_type: string
  display_name: string
  code: string
  logo_url: string
  min_amount: number
  max_amount: number
}

export interface PaymentMethodsResponse {
  data: PaymentChannelOption[]
  gateways: Record<PaymentGateway, { enabled: boolean; label: string }>
}

export interface OrderAddress {
  recipient: string
  phone: string
  province: string
  city: string
  district: string
  postal_code: string
  detail: string
}

export interface OrderItem {
  id: number
  name: string
  price: number
  qty: number
  subtotal: number
  product: Product | null
}

export interface OrderPayment {
  provider: string
  status: string
  external_ref: string | null
  paid_at: string | null
  channel?: string | null
  via?: string | null
  payment_no?: string | null
  trx_id?: string | null
  va_number?: string | null
  qr_string?: string | null
  payment_id?: string | null
  redirect_url?: string | null
}

export interface TrackingCheckpoint {
  at: string | null
  description: string
  status: string | null
}

export interface ShipmentTracking {
  fetched_at: string
  checkpoints: TrackingCheckpoint[]
  summary: string | null
}

export interface OrderEvent {
  id: number
  status: string | null
  title: string
  description: string | null
  meta: Record<string, unknown> | null
  at: string
}

export interface OrderShipment {
  courier: string | null
  service: string | null
  awb: string | null
  status: string
  cod_amount: number
  tracking: ShipmentTracking | null
}

export interface Order {
  id: number
  code: string
  status: OrderStatus
  subtotal: number
  shipping_cost: number
  handling_fee: number
  discount_amount: number
  voucher_code: string | null
  total: number
  payment_method: PaymentMethodType
  payment_gateway?: PaymentGateway
  payment_channel?: string
  address: OrderAddress
  expires_at: string | null
  created_at: string
  items: OrderItem[]
  payment: OrderPayment | null
  shipment: OrderShipment | null
  events?: OrderEvent[]
}

export interface ShippingOption {
  courier: string
  service: string
  cost: number
  estimate: string | null
}

export interface LibraryItem {
  id: number
  product_id: number
  name: string
  type: ProductType | null
  image: string | null
  order_code: string
  purchased_at: string | null
}

export type VoucherType = 'free_shipping' | 'discount_fixed' | 'discount_percent'

export interface Voucher {
  id: number
  code: string
  name: string
  type: VoucherType
  value: number
  min_order: number
  usage_limit: number | null
  used_count: number
  starts_at: string | null
  expires_at: string | null
  is_active: boolean
}

export interface CourierOption {
  code: string
  name: string
}

export interface AdminSettings {
  handling_fee: number
  store_name: string
  store_tagline: string
  store_email: string
  store_phone: string
  store_whatsapp: string
  store_address: string
  store_hours: string
  store_refund_days: number
  enabled_couriers: string[]
  available_couriers: CourierOption[]
  telegram_enabled: boolean
  telegram_has_token: boolean
  telegram_token_masked: string
  telegram_admin_chat_ids: string
  telegram_webhook_url: string
  telegram_webhook_configured: boolean
}

export interface Banner {
  id: number
  title: string | null
  subtitle: string | null
  image: string | null
  link: string | null
  sort_order: number
  is_active: boolean
}

export interface Review {
  id: number
  rating: number
  comment: string | null
  user: { name: string }
  created_at: string | null
}

export interface Conversation {
  id: number
  subject: string | null
  last_message_at: string | null
  unread?: number
  user?: string
}

export interface ChatMessage {
  id: number
  sender: 'user' | 'admin'
  content: string
  created_at: string | null
}
