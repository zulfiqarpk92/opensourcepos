import { StatusBar } from 'expo-status-bar';
import * as Notifications from 'expo-notifications';
import * as FileSystem from 'expo-file-system/legacy';
import * as Sharing from 'expo-sharing';
import * as SQLite from 'expo-sqlite';
import { useEffect, useMemo, useState } from 'react';
import {
  Alert,
  KeyboardAvoidingView,
  Modal,
  Platform,
  Pressable,
  SafeAreaView,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';

type Medicine = {
  id: number;
  name: string;
  batch: string;
  stock: number;
  price: number;
  expiry: string;
};

type Sale = {
  id: number;
  customer: string;
  amount: number;
  itemCount: number;
  createdAt: string;
  cashPaid: number;
  balanceDue: number;
};

type Customer = {
  id: number;
  name: string;
  phone: string;
  openingBalance: number;
  balance: number;
};

type Tab = 'Home' | 'Inventory' | 'Billing' | 'Sales' | 'Customers' | 'Summary';

const tabs: { name: Tab; icon: string }[] = [
  { name: 'Home', icon: '⌂' },
  { name: 'Inventory', icon: '▦' },
  { name: 'Billing', icon: '+' },
  { name: 'Sales', icon: '≡' },
  { name: 'Customers', icon: '♙' },
];

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldPlaySound: true,
    shouldSetBadge: true,
    shouldShowBanner: true,
    shouldShowList: true,
  }),
});

export default function App() {
  const [activeTab, setActiveTab] = useState<Tab>('Home');
  const [medicines, setMedicines] = useState<Medicine[]>([]);
  const [sales, setSales] = useState<Sale[]>([]);
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [search, setSearch] = useState('');
  const [showAdd, setShowAdd] = useState(false);
  const [showSale, setShowSale] = useState(false);
  const [showCustomer, setShowCustomer] = useState(false);
  const [cart, setCart] = useState<Medicine[]>([]);
  const [customer, setCustomer] = useState('');
  const [customerId, setCustomerId] = useState<number | null>(null);
  const [cashPaid, setCashPaid] = useState('');
  const [customerSearch, setCustomerSearch] = useState('');
  const [newCustomer, setNewCustomer] = useState({ name: '', phone: '', openingBalance: '' });
  const [ready, setReady] = useState(false);
  const [newMedicine, setNewMedicine] = useState({
    name: '',
    batch: '',
    stock: '',
    price: '',
    expiry: '',
  });

  useEffect(() => {
    // eslint-disable-next-line react-hooks/exhaustive-deps
    setupDatabase();
  }, []);

  useEffect(() => {
    if (Platform.OS !== 'web') setupNotifications();
  }, []);

  async function setupDatabase() {
    const db = await SQLite.openDatabaseAsync('medicare.db');
    await db.execAsync(`
      CREATE TABLE IF NOT EXISTS medicines (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        batch TEXT NOT NULL,
        stock INTEGER NOT NULL,
        price REAL NOT NULL,
        expiry TEXT NOT NULL
      );
      CREATE TABLE IF NOT EXISTS sales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer TEXT NOT NULL,
        amount REAL NOT NULL,
        itemCount INTEGER NOT NULL,
        createdAt TEXT NOT NULL
      );
      CREATE TABLE IF NOT EXISTS customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        phone TEXT NOT NULL,
        openingBalance REAL NOT NULL DEFAULT 0,
        balance REAL NOT NULL DEFAULT 0
      );
    `);

    const saleColumns = await db.getAllAsync<{ name: string }>('PRAGMA table_info(sales)');
    if (!saleColumns.some((column) => column.name === 'cashPaid')) {
      await db.execAsync('ALTER TABLE sales ADD COLUMN cashPaid REAL NOT NULL DEFAULT 0');
    }
    if (!saleColumns.some((column) => column.name === 'balanceDue')) {
      await db.execAsync('ALTER TABLE sales ADD COLUMN balanceDue REAL NOT NULL DEFAULT 0');
    }

    const first = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM medicines');
    if (first?.count === 0) {
      await db.runAsync(
        'INSERT INTO medicines (name, batch, stock, price, expiry) VALUES (?, ?, ?, ?, ?)',
        ['Paracetamol 500mg', 'PCM-4821', 120, 18, '2027-08-31'],
      );
      await db.runAsync(
        'INSERT INTO medicines (name, batch, stock, price, expiry) VALUES (?, ?, ?, ?, ?)',
        ['Azithromycin 250mg', 'AZT-0912', 8, 82, '2026-12-28'],
      );
      await db.runAsync(
        'INSERT INTO medicines (name, batch, stock, price, expiry) VALUES (?, ?, ?, ?, ?)',
        ['Cetirizine 10mg', 'CTZ-7734', 64, 24, '2027-11-30'],
      );
      await db.runAsync(
        'INSERT INTO medicines (name, batch, stock, price, expiry) VALUES (?, ?, ?, ?, ?)',
        ['Vitamin C 500mg', 'VTC-2208', 5, 95, '2027-01-31'],
      );
    }

    const unusedStylesOne = StyleSheet.create({
      safe: { flex: 1, backgroundColor: '#F7F9FC' },
      loading: { alignItems: 'center', justifyContent: 'center' },
      loadingText: { color: '#344054', fontSize: 16, fontWeight: '700' },
      scrollContent: { paddingHorizontal: 20, paddingBottom: 100 },
      fullScreen: { flex: 1, paddingHorizontal: 20, paddingBottom: 82 },
      header: { height: 82, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
      welcome: { color: '#667085', fontSize: 13, marginBottom: 3 },
      storeName: { color: '#101828', fontSize: 18, fontWeight: '700' },
      avatar: { width: 42, height: 42, borderRadius: 21, backgroundColor: '#DDEAF8', alignItems: 'center', justifyContent: 'center' },
      avatarText: { color: '#2D6A9F', fontWeight: '800' },
      sectionTitle: { color: '#101828', fontSize: 17, fontWeight: '700', marginTop: 10, marginBottom: 12 },
      statsGrid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between' },
      statCard: { width: '48.5%', height: 105, borderRadius: 14, padding: 14, marginBottom: 10 },
      statTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
      statIcon: { color: '#475467', fontSize: 16, fontWeight: '800' },
      statValue: { color: '#101828', fontSize: 16, fontWeight: '800' },
      statTitle: { color: '#667085', fontSize: 13, marginTop: 24 },
      sectionHeading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 12 },
      linkText: { color: '#2475A8', fontWeight: '700', fontSize: 13 },
      medicineRow: { minHeight: 76, borderRadius: 12, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', marginBottom: 8, borderWidth: 1, borderColor: '#EEF1F4' },
      medicineMain: { flex: 1, flexDirection: 'row', alignItems: 'center', minHeight: 74, paddingHorizontal: 12 },
      medicineIcon: { width: 42, height: 42, borderRadius: 10, backgroundColor: '#E8F3FF', alignItems: 'center', justifyContent: 'center', marginRight: 11 },
      medicineIconWarning: { backgroundColor: '#FFE8E6' },
      medicineIconText: { color: '#2475A8', fontWeight: '800', fontSize: 12 },
      medicineInfo: { flex: 1 },
      medicineName: { color: '#101828', fontSize: 14, fontWeight: '700', marginBottom: 5 },
      medicineMeta: { color: '#98A2B3', fontSize: 11 },
      stockArea: { alignItems: 'flex-end', marginLeft: 8 },
      stockText: { color: '#101828', fontSize: 15, fontWeight: '800' },
      lowStockText: { color: '#D92D20' },
      stockLabel: { color: '#98A2B3', fontSize: 10, marginTop: 3 },
      deleteButton: { width: 36, height: 74, alignItems: 'center', justifyContent: 'center' },
      deleteText: { color: '#D92D20', fontSize: 24 },
      alertRow: { minHeight: 62, borderRadius: 12, backgroundColor: '#FFF7E8', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, marginBottom: 8 },
      expiredRow: { backgroundColor: '#FFE8E6' },
      alertIcon: { width: 34, height: 34, borderRadius: 17, backgroundColor: '#FFFFFF', color: '#D92D20', textAlign: 'center', lineHeight: 34, fontWeight: '800', marginRight: 10 },
      alertTextWrap: { flex: 1 },
      alertName: { color: '#101828', fontSize: 14, fontWeight: '700' },
      alertMeta: { color: '#667085', fontSize: 11, marginTop: 4 },
      quickGrid: { flexDirection: 'row', gap: 10 },
      quickButton: { flex: 1, height: 82, borderRadius: 14, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#EEF1F4', alignItems: 'center', justifyContent: 'center' },
      quickIcon: { color: '#2475A8', fontSize: 20, fontWeight: '800', marginBottom: 7 },
      quickText: { color: '#344054', fontSize: 13, fontWeight: '700' },
      summaryQuickButton: { height: 86, borderRadius: 14, backgroundColor: '#2475A8', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, marginTop: 10, marginBottom: 12 },
      summaryQuickIcon: { width: 48, height: 48, borderRadius: 24, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center', marginRight: 12 },
      summaryQuickIconText: { color: '#2475A8', fontSize: 20, fontWeight: '800' },
      summaryQuickInfo: { flex: 1 },
      summaryQuickTitle: { color: '#FFFFFF', fontSize: 16, fontWeight: '800' },
      summaryQuickMeta: { color: '#D4E8F7', fontSize: 12, marginTop: 5 },
      summaryQuickArrow: { color: '#FFFFFF', fontSize: 30 },
      pageTitleRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
      pageTitle: { color: '#101828', fontSize: 23, fontWeight: '800', marginBottom: 12 },
      addButton: { backgroundColor: '#2475A8', borderRadius: 9, paddingHorizontal: 14, height: 38, alignItems: 'center', justifyContent: 'center', marginBottom: 12 },
      addButtonText: { color: '#FFFFFF', fontWeight: '700' },
      searchBox: { height: 48, borderRadius: 12, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#E4E7EC', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 13, marginBottom: 12 },
      searchIcon: { color: '#667085', fontSize: 18, marginRight: 8 },
      searchInput: { flex: 1, color: '#101828', fontSize: 14 },
      inventoryList: { paddingBottom: 20 },
      emptyText: { color: '#98A2B3', textAlign: 'center', marginTop: 30 },
      billingList: { flex: 1 },
      billFooter: { height: 78, backgroundColor: '#FFFFFF', borderTopWidth: 1, borderTopColor: '#E4E7EC', flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginHorizontal: -20, paddingHorizontal: 20 },
      billLabel: { color: '#667085', fontSize: 12 },
      billTotal: { color: '#101828', fontSize: 20, fontWeight: '800', marginTop: 3 },
      completeButton: { height: 46, borderRadius: 10, backgroundColor: '#2475A8', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18 },
      disabledButton: { backgroundColor: '#A8C5D8' },
      completeButtonText: { color: '#FFFFFF', fontWeight: '800' },
      salesSummary: { height: 130, borderRadius: 16, backgroundColor: '#2475A8', padding: 18, marginBottom: 8 },
      salesLabel: { color: '#D4E8F7', fontSize: 13 },
      salesAmount: { color: '#FFFFFF', fontSize: 27, fontWeight: '800', marginTop: 7 },
      salesGrowth: { color: '#CDE7D8', fontSize: 12, marginTop: 8 },
      saleRow: { height: 68, borderRadius: 12, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, marginBottom: 8, borderWidth: 1, borderColor: '#EEF1F4' },
      saleIcon: { width: 38, height: 38, borderRadius: 19, backgroundColor: '#E8F3FF', alignItems: 'center', justifyContent: 'center', marginRight: 10 },
      saleIconText: { color: '#2475A8' },
      saleInfo: { flex: 1 },
      saleName: { color: '#101828', fontWeight: '700', fontSize: 14 },
      saleMeta: { color: '#98A2B3', fontSize: 11, marginTop: 4 },
      saleAmount: { color: '#101828', fontWeight: '800', fontSize: 13 },
      tabBar: { position: 'absolute', left: 0, right: 0, bottom: 0, height: 72, backgroundColor: '#FFFFFF', borderTopWidth: 1, borderTopColor: '#E4E7EC', flexDirection: 'row' },
      tabItem: { flex: 1, alignItems: 'center', justifyContent: 'center' },
      tabIcon: { color: '#98A2B3', fontSize: 20, height: 24 },
      tabIconActive: { color: '#2475A8' },
      tabText: { color: '#98A2B3', fontSize: 11, marginTop: 2 },
      tabTextActive: { color: '#2475A8', fontWeight: '800' },
      modalBackdrop: { flex: 1, backgroundColor: 'rgba(16,24,40,0.38)', justifyContent: 'flex-end' },
      modalCard: { backgroundColor: '#FFFFFF', borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 20, paddingBottom: 32 },
      saleModal: { borderBottomLeftRadius: 0, borderBottomRightRadius: 0 },
      modalHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
      modalTitle: { color: '#101828', fontSize: 20, fontWeight: '800', marginBottom: 12 },
      modalClose: { color: '#667085', fontSize: 28, lineHeight: 30 },
      modalInput: { height: 48, borderRadius: 10, borderWidth: 1, borderColor: '#E4E7EC', paddingHorizontal: 13, marginBottom: 10, color: '#101828' },
      saveButton: { height: 50, borderRadius: 10, backgroundColor: '#2475A8', alignItems: 'center', justifyContent: 'center', marginTop: 4 },
      saveButtonText: { color: '#FFFFFF', fontWeight: '800', fontSize: 15 },
      checkoutSummary: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginVertical: 10 },
    });
    void unusedStylesOne;

    const unusedStylesTwo = StyleSheet.create({
      safe: { flex: 1, backgroundColor: '#F7F9FC' },
      loading: { alignItems: 'center', justifyContent: 'center' },
      loadingText: { color: '#344054', fontSize: 16, fontWeight: '700' },
      scrollContent: { paddingHorizontal: 20, paddingBottom: 100 },
      fullScreen: { flex: 1, paddingHorizontal: 20, paddingBottom: 82 },
      header: { height: 82, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
      welcome: { color: '#667085', fontSize: 13, marginBottom: 3 },
      storeName: { color: '#101828', fontSize: 18, fontWeight: '700' },
      avatar: { width: 42, height: 42, borderRadius: 21, backgroundColor: '#DDEAF8', alignItems: 'center', justifyContent: 'center' },
      avatarText: { color: '#2D6A9F', fontWeight: '800' },
      sectionTitle: { color: '#101828', fontSize: 17, fontWeight: '700', marginTop: 10, marginBottom: 12 },
      statsGrid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between' },
      statCard: { width: '48.5%', height: 105, borderRadius: 14, padding: 14, marginBottom: 10 },
      statTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
      statIcon: { color: '#475467', fontSize: 16, fontWeight: '800' },
      statValue: { color: '#101828', fontSize: 16, fontWeight: '800' },
      statTitle: { color: '#667085', fontSize: 13, marginTop: 24 },
      sectionHeading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 12 },
      linkText: { color: '#2475A8', fontWeight: '700', fontSize: 13 },
      medicineRow: { minHeight: 76, borderRadius: 12, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', marginBottom: 8, borderWidth: 1, borderColor: '#EEF1F4' },
      medicineMain: { flex: 1, flexDirection: 'row', alignItems: 'center', minHeight: 74, paddingHorizontal: 12 },
      medicineIcon: { width: 42, height: 42, borderRadius: 10, backgroundColor: '#E8F3FF', alignItems: 'center', justifyContent: 'center', marginRight: 11 },
      medicineIconWarning: { backgroundColor: '#FFE8E6' },
      medicineIconText: { color: '#2475A8', fontWeight: '800', fontSize: 12 },
      medicineInfo: { flex: 1 },
      medicineName: { color: '#101828', fontSize: 14, fontWeight: '700', marginBottom: 5 },
      medicineMeta: { color: '#98A2B3', fontSize: 11 },
      stockArea: { alignItems: 'flex-end', marginLeft: 8 },
      stockText: { color: '#101828', fontSize: 15, fontWeight: '800' },
      lowStockText: { color: '#D92D20' },
      stockLabel: { color: '#98A2B3', fontSize: 10, marginTop: 3 },
      deleteButton: { width: 36, height: 74, alignItems: 'center', justifyContent: 'center' },
      deleteText: { color: '#D92D20', fontSize: 24 },
      alertRow: { minHeight: 62, borderRadius: 12, backgroundColor: '#FFF7E8', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, marginBottom: 8 },
      expiredRow: { backgroundColor: '#FFE8E6' },
      alertIcon: { width: 34, height: 34, borderRadius: 17, backgroundColor: '#FFFFFF', color: '#D92D20', textAlign: 'center', lineHeight: 34, fontWeight: '800', marginRight: 10 },
      alertTextWrap: { flex: 1 },
      alertName: { color: '#101828', fontSize: 14, fontWeight: '700' },
      alertMeta: { color: '#667085', fontSize: 11, marginTop: 4 },
      quickGrid: { flexDirection: 'row', gap: 10 },
      quickButton: { flex: 1, height: 82, borderRadius: 14, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#EEF1F4', alignItems: 'center', justifyContent: 'center' },
      quickIcon: { color: '#2475A8', fontSize: 20, fontWeight: '800', marginBottom: 7 },
      quickText: { color: '#344054', fontSize: 13, fontWeight: '700' },
      pageTitleRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
      pageTitle: { color: '#101828', fontSize: 23, fontWeight: '800', marginBottom: 12 },
      addButton: { backgroundColor: '#2475A8', borderRadius: 9, paddingHorizontal: 14, height: 38, alignItems: 'center', justifyContent: 'center', marginBottom: 12 },
      addButtonText: { color: '#FFFFFF', fontWeight: '700' },
      searchBox: { height: 48, borderRadius: 12, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#E4E7EC', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 13, marginBottom: 12 },
      searchIcon: { color: '#667085', fontSize: 18, marginRight: 8 },
      searchInput: { flex: 1, color: '#101828', fontSize: 14 },
      inventoryList: { paddingBottom: 20 },
      emptyText: { color: '#98A2B3', textAlign: 'center', marginTop: 30 },
      billingList: { flex: 1 },
      billFooter: { height: 78, backgroundColor: '#FFFFFF', borderTopWidth: 1, borderTopColor: '#E4E7EC', flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginHorizontal: -20, paddingHorizontal: 20 },
      billLabel: { color: '#667085', fontSize: 12 },
      billTotal: { color: '#101828', fontSize: 20, fontWeight: '800', marginTop: 3 },
      completeButton: { height: 46, borderRadius: 10, backgroundColor: '#2475A8', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18 },
      disabledButton: { backgroundColor: '#A8C5D8' },
      completeButtonText: { color: '#FFFFFF', fontWeight: '800' },
      salesSummary: { height: 130, borderRadius: 16, backgroundColor: '#2475A8', padding: 18, marginBottom: 8 },
      salesLabel: { color: '#D4E8F7', fontSize: 13 },
      salesAmount: { color: '#FFFFFF', fontSize: 27, fontWeight: '800', marginTop: 7 },
      salesGrowth: { color: '#CDE7D8', fontSize: 12, marginTop: 8 },
      saleRow: { height: 68, borderRadius: 12, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, marginBottom: 8, borderWidth: 1, borderColor: '#EEF1F4' },
      saleIcon: { width: 38, height: 38, borderRadius: 19, backgroundColor: '#E8F3FF', alignItems: 'center', justifyContent: 'center', marginRight: 10 },
      saleIconText: { color: '#2475A8' },
      saleInfo: { flex: 1 },
      saleName: { color: '#101828', fontWeight: '700', fontSize: 14 },
      saleMeta: { color: '#98A2B3', fontSize: 11, marginTop: 4 },
      saleAmount: { color: '#101828', fontWeight: '800', fontSize: 13 },
      tabBar: { position: 'absolute', left: 0, right: 0, bottom: 0, height: 72, backgroundColor: '#FFFFFF', borderTopWidth: 1, borderTopColor: '#E4E7EC', flexDirection: 'row' },
      tabItem: { flex: 1, alignItems: 'center', justifyContent: 'center' },
      tabIcon: { color: '#98A2B3', fontSize: 20, height: 24 },
      tabIconActive: { color: '#2475A8' },
      tabText: { color: '#98A2B3', fontSize: 11, marginTop: 2 },
      tabTextActive: { color: '#2475A8', fontWeight: '800' },
      modalBackdrop: { flex: 1, backgroundColor: 'rgba(16,24,40,0.38)', justifyContent: 'flex-end' },
      modalCard: { backgroundColor: '#FFFFFF', borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 20, paddingBottom: 32 },
      saleModal: { borderBottomLeftRadius: 0, borderBottomRightRadius: 0 },
      modalHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
      modalTitle: { color: '#101828', fontSize: 20, fontWeight: '800', marginBottom: 12 },
      modalClose: { color: '#667085', fontSize: 28, lineHeight: 30 },
      modalInput: { height: 48, borderRadius: 10, borderWidth: 1, borderColor: '#E4E7EC', paddingHorizontal: 13, marginBottom: 10, color: '#101828' },
      saveButton: { height: 50, borderRadius: 10, backgroundColor: '#2475A8', alignItems: 'center', justifyContent: 'center', marginTop: 4 },
      saveButtonText: { color: '#FFFFFF', fontWeight: '800', fontSize: 15 },
      checkoutSummary: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginVertical: 10 },
    });
    void unusedStylesTwo;
    await refreshDatabase();
  }

  async function refreshDatabase() {
    const db = await SQLite.openDatabaseAsync('medicare.db');
    const medicineRows = await db.getAllAsync<Medicine>('SELECT * FROM medicines ORDER BY name');
    const saleRows = await db.getAllAsync<Sale>('SELECT * FROM sales ORDER BY id DESC');
    const customerRows = await db.getAllAsync<Customer>('SELECT * FROM customers ORDER BY name');
    setMedicines(medicineRows);
    setSales(saleRows);
    setCustomers(customerRows);
    setReady(true);
  }

  async function setupNotifications() {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('medicare-alerts', {
        name: 'MediCare alerts',
        importance: 4,
        vibrationPattern: [0, 250, 250, 250],
        lightColor: '#2475A8',
      });
    }
    const permission = await Notifications.getPermissionsAsync();
    if (permission.status !== 'granted') {
      await Notifications.requestPermissionsAsync();
    }
  }

  const filteredMedicines = useMemo(
    () => medicines.filter((item) => `${item.name} ${item.batch}`.toLowerCase().includes(search.toLowerCase())),
    [medicines, search],
  );

  const lowStock = medicines.filter((item) => item.stock < 10);
  const expiringSoon = medicines.filter((item) => {
    const expiry = new Date(`${item.expiry}T23:59:59`);
    const days = (expiry.getTime() - Date.now()) / 86400000;
    return days >= 0 && days <= 60;
  });
  const expired = medicines.filter((item) => new Date(`${item.expiry}T23:59:59`).getTime() < Date.now());
  const cartTotal = cart.reduce((sum, item) => sum + item.price, 0);
  const todaySales = sales
    .filter((sale) => sale.createdAt.slice(0, 10) === new Date().toISOString().slice(0, 10))
    .reduce((sum, sale) => sum + sale.amount, 0);
  const totalInventoryUnits = medicines.reduce((sum, item) => sum + item.stock, 0);
  const totalInventoryValue = medicines.reduce((sum, item) => sum + item.stock * item.price, 0);
  const totalDue = customers.reduce((sum, item) => sum + item.balance, 0);
  const totalCashSales = sales.reduce((sum, sale) => sum + (sale.cashPaid ?? 0), 0);
  const todayCashSales = sales
    .filter((sale) => sale.createdAt.slice(0, 10) === new Date().toISOString().slice(0, 10))
    .reduce((sum, sale) => sum + (sale.cashPaid ?? 0), 0);

  async function addMedicine() {
    const stock = Number(newMedicine.stock);
    const price = Number(newMedicine.price);
    if (!newMedicine.name.trim() || !newMedicine.stock || !newMedicine.price) {
      Alert.alert('Details missing', 'Name, stock and price are required.');
      return;
    }
    if (!Number.isFinite(stock) || !Number.isFinite(price) || stock < 0 || price < 0) {
      Alert.alert('Invalid value', 'Stock and price must be valid positive numbers.');
      return;
    }

    const db = await SQLite.openDatabaseAsync('medicare.db');
    await db.runAsync(
      'INSERT INTO medicines (name, batch, stock, price, expiry) VALUES (?, ?, ?, ?, ?)',
      [
        newMedicine.name.trim(),
        newMedicine.batch.trim() || 'N/A',
        stock,
        price,
        newMedicine.expiry.trim() || '2099-12-31',
      ],
    );
    await refreshDatabase();
    await scheduleMedicineAlerts();
    setNewMedicine({ name: '', batch: '', stock: '', price: '', expiry: '' });
    setShowAdd(false);
  }

  async function scheduleMedicineAlerts() {
    if (Platform.OS === 'web') return;
    await Notifications.cancelAllScheduledNotificationsAsync();
    await Notifications.scheduleNotificationAsync({
      content: {
        title: 'MediCare inventory check',
        body: `${lowStock.length + expiringSoon.length + expired.length} stock/expiry alert(s) need your attention.`,
      },
      trigger: {
        type: Notifications.SchedulableTriggerInputTypes.TIME_INTERVAL,
        seconds: 5,
      },
    });
  }

  async function completeSale() {
    if (!cart.length) {
      Alert.alert('Empty bill', 'Add at least one medicine.');
      return;
    }
    const paid = Number(cashPaid);
    if (!cashPaid.trim() || !Number.isFinite(paid) || paid < 0) {
      Alert.alert('Cash required', 'Enter the cash received. Use 0 if no cash was received.');
      return;
    }
    if (paid > cartTotal) {
      Alert.alert('Invalid cash', 'Cash received cannot be more than the bill amount.');
      return;
    }
    const balanceDue = cartTotal - paid;
    const db = await SQLite.openDatabaseAsync('medicare.db');
    for (const item of cart) {
      await db.runAsync('UPDATE medicines SET stock = stock - 1 WHERE id = ?', [item.id]);
    }
    await db.runAsync(
      'INSERT INTO sales (customer, amount, itemCount, createdAt, cashPaid, balanceDue) VALUES (?, ?, ?, ?, ?, ?)',
      [customer.trim() || 'Walk-in customer', cartTotal, cart.length, new Date().toISOString(), paid, balanceDue],
    );
    if (customerId) {
      await db.runAsync(
        'UPDATE customers SET balance = balance + ? WHERE id = ?',
        [balanceDue, customerId],
      );
    }
    await refreshDatabase();
    setCart([]);
    setCustomer('');
    setCustomerId(null);
    setCashPaid('');
    setShowSale(false);
    Alert.alert(
      'Sale completed',
      `Bill: Rs. ${cartTotal}\nCash: Rs. ${paid}\nBalance: Rs. ${balanceDue}`,
    );
  }

  async function backupAppData() {
    const db = await SQLite.openDatabaseAsync('medicare.db');
    const [medicineRows, saleRows, customerRows] = await Promise.all([
      db.getAllAsync<Medicine>('SELECT * FROM medicines ORDER BY id'),
      db.getAllAsync<Sale>('SELECT * FROM sales ORDER BY id'),
      db.getAllAsync<Customer>('SELECT * FROM customers ORDER BY id'),
    ]);
    const backup = {
      app: 'MediCare',
      backupCreatedAt: new Date().toISOString(),
      medicines: medicineRows,
      sales: saleRows,
      customers: customerRows,
    };
    const json = JSON.stringify(backup, null, 2);
    const fileName = `medicare-backup-${new Date().toISOString().slice(0, 10)}.json`;

    if (Platform.OS === 'web') {
      const blob = new Blob([json], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = fileName;
      anchor.click();
      URL.revokeObjectURL(url);
      Alert.alert('Backup downloaded', fileName);
      return;
    }

    if (!FileSystem.documentDirectory) {
      Alert.alert('Backup failed', 'The app storage folder is unavailable.');
      return;
    }
    const fileUri = `${FileSystem.documentDirectory}${fileName}`;
    await FileSystem.writeAsStringAsync(fileUri, json, {
      encoding: FileSystem.EncodingType.UTF8,
    });
    const available = await Sharing.isAvailableAsync();
    if (!available) {
      Alert.alert('Backup saved', fileUri);
      return;
    }
    await Sharing.shareAsync(fileUri, {
      mimeType: 'application/json',
      dialogTitle: 'Save or upload MediCare backup',
      UTI: 'public.json',
    });
  }

  async function addCustomer() {
    const openingBalance = Number(newCustomer.openingBalance);
    if (!newCustomer.name.trim()) {
      Alert.alert('Customer name required', 'Enter the customer name.');
      return;
    }
    if (!newCustomer.openingBalance.trim()) {
      setNewCustomer((item) => ({ ...item, openingBalance: '0' }));
    }
    if (!Number.isFinite(openingBalance) || openingBalance < 0) {
      Alert.alert('Invalid balance', 'Opening balance must be 0 or a positive amount.');
      return;
    }
    const db = await SQLite.openDatabaseAsync('medicare.db');
    await db.runAsync(
      'INSERT INTO customers (name, phone, openingBalance, balance) VALUES (?, ?, ?, ?)',
      [newCustomer.name.trim(), newCustomer.phone.trim(), openingBalance, openingBalance],
    );
    await refreshDatabase();
    setNewCustomer({ name: '', phone: '', openingBalance: '' });
    setShowCustomer(false);
  }

  async function deleteMedicine(item: Medicine) {
    Alert.alert('Delete medicine?', item.name, [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          const db = await SQLite.openDatabaseAsync('medicare.db');
          await db.runAsync('DELETE FROM medicines WHERE id = ?', [item.id]);
          await refreshDatabase();
        },
      },
    ]);
  }

  const Header = () => (
    <View style={styles.header}>
      <View>
        <Text style={styles.welcome}>Good morning</Text>
        <Text style={styles.storeName}>MediCare Pharmacy</Text>
      </View>
      <View style={styles.avatar}><Text style={styles.avatarText}>MC</Text></View>
    </View>
  );

  const StatCard = ({ title, value, tone, icon }: { title: string; value: string; tone: string; icon: string }) => (
    <View style={[styles.statCard, { backgroundColor: tone }]}>
      <View style={styles.statTop}>
        <Text style={styles.statIcon}>{icon}</Text>
        <Text style={styles.statValue}>{value}</Text>
      </View>
      <Text style={styles.statTitle}>{title}</Text>
    </View>
  );

  const MedicineRow = ({ item, selectable = false }: { item: Medicine; selectable?: boolean }) => (
    <View style={styles.medicineRow}>
      <Pressable style={styles.medicineMain} onPress={() => selectable && setCart((items) => [...items, item])}>
        <View style={[styles.medicineIcon, (item.stock < 10 || item.expiry === '2099-12-31') && styles.medicineIconWarning]}>
          <Text style={styles.medicineIconText}>Rx</Text>
        </View>
        <View style={styles.medicineInfo}>
          <Text style={styles.medicineName}>{item.name}</Text>
          <Text style={styles.medicineMeta}>
            {item.batch && item.batch !== 'N/A' ? `${item.batch}  •  ` : ''}Exp: {item.expiry}
          </Text>
        </View>
        <View style={styles.stockArea}>
          <Text style={[styles.stockText, item.stock < 10 && styles.lowStockText]}>{item.stock}</Text>
          <Text style={styles.stockLabel}>Rs. {item.price}</Text>
        </View>
      </Pressable>
      {!selectable && (
        <Pressable style={styles.deleteButton} onPress={() => deleteMedicine(item)}>
          <Text style={styles.deleteText}>×</Text>
        </Pressable>
      )}
    </View>
  );

  const renderHome = () => (
    <ScrollView showsVerticalScrollIndicator={false} contentContainerStyle={styles.scrollContent}>
      <Header />
      <Text style={styles.sectionTitle}>Today at a glance</Text>
      <View style={styles.statsGrid}>
        <StatCard title="Today's sales" value={`Rs. ${todaySales.toLocaleString()}`} tone="#E8F3FF" icon="₨" />
        <StatCard title="Bills today" value={String(sales.filter((sale) => sale.createdAt.slice(0, 10) === new Date().toISOString().slice(0, 10)).length)} tone="#FFF2D8" icon="▤" />
        <StatCard title="Low stock" value={String(lowStock.length)} tone="#FFE8E6" icon="!" />
        <StatCard title="Expiry alerts" value={String(expired.length + expiringSoon.length)} tone="#FFF0D9" icon="⌛" />
      </View>

      {(expired.length > 0 || expiringSoon.length > 0) && (
        <>
          <View style={styles.sectionHeading}>
            <Text style={styles.sectionTitle}>Expiry alert</Text>
          </View>
          {[...expired, ...expiringSoon].slice(0, 3).map((item) => (
            <View key={item.id} style={[styles.alertRow, expired.some((entry) => entry.id === item.id) && styles.expiredRow]}>
              <Text style={styles.alertIcon}>!</Text>
              <View style={styles.alertTextWrap}>
                <Text style={styles.alertName}>{item.name}</Text>
                <Text style={styles.alertMeta}>{expired.some((entry) => entry.id === item.id) ? 'Expired' : 'Expires soon'} • {item.expiry}</Text>
              </View>
            </View>
          ))}
        </>
      )}

      <View style={styles.sectionHeading}>
        <Text style={styles.sectionTitle}>Low stock alert</Text>
        <Pressable onPress={() => setActiveTab('Inventory')}><Text style={styles.linkText}>View all</Text></Pressable>
      </View>
      {lowStock.slice(0, 4).map((item) => <MedicineRow key={item.id} item={item} />)}

      <View style={styles.sectionHeading}><Text style={styles.sectionTitle}>Quick actions</Text></View>
      <View style={styles.quickGrid}>
        <Pressable style={styles.quickButton} onPress={() => setActiveTab('Billing')}>
          <Text style={styles.quickIcon}>+</Text><Text style={styles.quickText}>New bill</Text>
        </Pressable>
        <Pressable style={styles.quickButton} onPress={() => setShowAdd(true)}>
          <Text style={styles.quickIcon}>▦</Text><Text style={styles.quickText}>Add medicine</Text>
        </Pressable>
      </View>
      <Pressable style={styles.summaryQuickButton} onPress={() => setActiveTab('Summary')}>
        <View style={styles.summaryQuickIcon}><Text style={styles.summaryQuickIconText}>₨</Text></View>
        <View style={styles.summaryQuickInfo}>
          <Text style={styles.summaryQuickTitle}>View summary</Text>
          <Text style={styles.summaryQuickMeta}>Inventory • Due • Cash sales</Text>
        </View>
        <Text style={styles.summaryQuickArrow}>›</Text>
      </Pressable>
    </ScrollView>
  );

  const renderInventory = () => (
    <View style={styles.fullScreen}>
      <Header />
      <View style={styles.pageTitleRow}>
        <Text style={styles.pageTitle}>Inventory</Text>
        <Pressable style={styles.addButton} onPress={() => setShowAdd(true)}><Text style={styles.addButtonText}>+ Add</Text></Pressable>
      </View>
      <View style={styles.searchBox}>
        <Text style={styles.searchIcon}>⌕</Text>
        <TextInput value={search} onChangeText={setSearch} placeholder="Search medicine or batch" placeholderTextColor="#98A2B3" style={styles.searchInput} />
      </View>
      <ScrollView showsVerticalScrollIndicator={false} contentContainerStyle={styles.inventoryList}>
        {filteredMedicines.map((item) => <MedicineRow key={item.id} item={item} />)}
        {filteredMedicines.length === 0 && <Text style={styles.emptyText}>No medicines found</Text>}
      </ScrollView>
    </View>
  );

  const renderBilling = () => (
    <View style={styles.fullScreen}>
      <Header />
      <Text style={styles.pageTitle}>New bill</Text>
      <View style={styles.searchBox}>
        <Text style={styles.searchIcon}>⌕</Text>
        <TextInput value={search} onChangeText={setSearch} placeholder="Search medicine" placeholderTextColor="#98A2B3" style={styles.searchInput} />
      </View>
      <ScrollView style={styles.billingList} showsVerticalScrollIndicator={false}>
        {filteredMedicines.filter((item) => item.stock > 0).map((item) => <MedicineRow key={item.id} item={item} selectable />)}
      </ScrollView>
      <View style={styles.billFooter}>
        <View><Text style={styles.billLabel}>{cart.length} item(s)</Text><Text style={styles.billTotal}>Rs. {cartTotal}</Text></View>
        <Pressable style={[styles.completeButton, cart.length === 0 && styles.disabledButton]} onPress={() => cart.length && setShowSale(true)}>
          <Text style={styles.completeButtonText}>Checkout</Text>
        </Pressable>
      </View>
    </View>
  );

  const renderSales = () => (
    <View style={styles.fullScreen}>
      <Header />
      <Text style={styles.pageTitle}>Sales</Text>
      <View style={styles.salesSummary}>
        <Text style={styles.salesLabel}>{"Today's sales"}</Text>
        <Text style={styles.salesAmount}>Rs. {todaySales.toLocaleString()}</Text>
        <Text style={styles.salesGrowth}>{sales.length} completed bill(s)</Text>
      </View>
      <Text style={styles.sectionTitle}>Recent bills</Text>
      <ScrollView showsVerticalScrollIndicator={false}>
        {sales.map((sale) => (
          <View style={styles.saleRow} key={sale.id}>
            <View style={styles.saleIcon}><Text style={styles.saleIconText}>▤</Text></View>
            <View style={styles.saleInfo}>
              <Text style={styles.saleName}>{sale.customer}</Text>
              <Text style={styles.saleMeta}>#{sale.id}  •  Cash Rs. {sale.cashPaid ?? 0}  •  Balance Rs. {sale.balanceDue ?? 0}</Text>
            </View>
            <Text style={styles.saleAmount}>Rs. {sale.amount}</Text>
          </View>
        ))}
        {sales.length === 0 && <Text style={styles.emptyText}>No sales yet</Text>}
      </ScrollView>
    </View>
  );

  const renderSummary = () => (
    <View style={styles.fullScreen}>
      <Header />
      <Text style={styles.pageTitle}>Summary</Text>
      <ScrollView showsVerticalScrollIndicator={false} contentContainerStyle={styles.summaryContent}>
        <Pressable style={styles.backupButton} onPress={backupAppData}>
          <Text style={styles.backupIcon}>⇩</Text>
          <View style={styles.backupTextWrap}>
            <Text style={styles.backupTitle}>Backup app data</Text>
            <Text style={styles.backupMeta}>Save locally or share to Google Drive</Text>
          </View>
          <Text style={styles.backupArrow}>›</Text>
        </Pressable>

        <View style={styles.summaryCard}>
          <View style={[styles.summaryIcon, { backgroundColor: '#E8F3FF' }]}>
            <Text style={[styles.summaryIconText, { color: '#2475A8' }]}>▦</Text>
          </View>
          <View style={styles.summaryInfo}>
            <Text style={styles.summaryLabel}>Total inventory</Text>
            <Text style={styles.summaryValue}>Rs. {totalInventoryValue.toLocaleString()}</Text>
            <Text style={styles.summaryMeta}>{totalInventoryUnits} unit(s) in stock</Text>
          </View>
        </View>

        <View style={styles.summaryCard}>
          <View style={[styles.summaryIcon, { backgroundColor: '#FFE8E6' }]}>
            <Text style={[styles.summaryIconText, { color: '#D92D20' }]}>!</Text>
          </View>
          <View style={styles.summaryInfo}>
            <Text style={styles.summaryLabel}>Total due</Text>
            <Text style={[styles.summaryValue, totalDue > 0 && { color: '#D92D20' }]}>
              Rs. {totalDue.toLocaleString()}
            </Text>
            <Text style={styles.summaryMeta}>{customers.filter((item) => item.balance > 0).length} customer(s) with balance</Text>
          </View>
        </View>

        <View style={styles.summaryCard}>
          <View style={[styles.summaryIcon, { backgroundColor: '#E8F7EF' }]}>
            <Text style={[styles.summaryIconText, { color: '#168A58' }]}>₨</Text>
          </View>
          <View style={styles.summaryInfo}>
            <Text style={styles.summaryLabel}>Cash sale total</Text>
            <Text style={[styles.summaryValue, { color: '#168A58' }]}>
              Rs. {totalCashSales.toLocaleString()}
            </Text>
            <Text style={styles.summaryMeta}>Today: Rs. {todayCashSales.toLocaleString()}</Text>
          </View>
        </View>
      </ScrollView>
    </View>
  );

  const renderCustomers = () => {
    const filteredCustomers = customers.filter((item) =>
      `${item.name} ${item.phone}`.toLowerCase().includes(customerSearch.toLowerCase()),
    );
    return (
      <View style={styles.fullScreen}>
        <Header />
        <View style={styles.pageTitleRow}>
          <Text style={styles.pageTitle}>Customers</Text>
          <Pressable style={styles.addButton} onPress={() => setShowCustomer(true)}>
            <Text style={styles.addButtonText}>+ Add</Text>
          </Pressable>
        </View>
        <View style={styles.searchBox}>
          <Text style={styles.searchIcon}>⌕</Text>
          <TextInput
            value={customerSearch}
            onChangeText={setCustomerSearch}
            placeholder="Search customer or phone"
            placeholderTextColor="#98A2B3"
            style={styles.searchInput}
          />
        </View>
        <ScrollView showsVerticalScrollIndicator={false}>
          {filteredCustomers.map((item) => (
            <View style={styles.saleRow} key={item.id}>
              <View style={styles.saleIcon}><Text style={styles.saleIconText}>{item.name.charAt(0).toUpperCase()}</Text></View>
              <View style={styles.saleInfo}>
                <Text style={styles.saleName}>{item.name}</Text>
                <Text style={styles.saleMeta}>{item.phone || 'No phone'}</Text>
              </View>
              <View style={styles.stockArea}>
                <Text style={[styles.stockText, item.balance > 0 && styles.lowStockText]}>
                  Rs. {item.balance.toLocaleString()}
                </Text>
                <Text style={styles.saleMeta}>Balance</Text>
              </View>
            </View>
          ))}
          {filteredCustomers.length === 0 && <Text style={styles.emptyText}>No customers found</Text>}
        </ScrollView>
      </View>
    );
  };

  if (!ready) {
    return <SafeAreaView style={[styles.safe, styles.loading]}><Text style={styles.loadingText}>Loading MediCare...</Text></SafeAreaView>;
  }

  return (
    <SafeAreaView style={styles.safe}>
      <StatusBar style="dark" />
      {activeTab === 'Home' && renderHome()}
      {activeTab === 'Inventory' && renderInventory()}
      {activeTab === 'Billing' && renderBilling()}
      {activeTab === 'Sales' && renderSales()}
      {activeTab === 'Customers' && renderCustomers()}
      {activeTab === 'Summary' && renderSummary()}

      <View style={[styles.tabBar, { bottom: 20, height: 78 }]}>
        {tabs.map((tab) => {
          const active = activeTab === tab.name;
          return (
            <Pressable key={tab.name} style={styles.tabItem} onPress={() => setActiveTab(tab.name)}>
              <Text style={[styles.tabIcon, active && styles.tabIconActive]}>{tab.icon}</Text>
              <Text style={[styles.tabText, active && styles.tabTextActive]}>{tab.name}</Text>
            </Pressable>
          );
        })}
      </View>

      <Modal visible={showAdd} transparent animationType="slide" onRequestClose={() => setShowAdd(false)}>
        <KeyboardAvoidingView
          style={styles.modalBackdrop}
          behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
        >
          <ScrollView
            style={{ width: '100%', maxHeight: '88%' }}
            contentContainerStyle={{ flexGrow: 1, justifyContent: 'flex-end' }}
            keyboardShouldPersistTaps="handled"
            showsVerticalScrollIndicator={false}
          >
            <View style={styles.modalCard}>
              <View style={styles.modalHeader}>
                <Text style={styles.modalTitle}>Add medicine</Text>
                <Pressable onPress={() => setShowAdd(false)}><Text style={styles.modalClose}>×</Text></Pressable>
              </View>
              {[
                ['name', 'Medicine name'],
                ['batch', 'Batch number (optional)'],
                ['stock', 'Stock quantity'],
                ['price', 'Price (Rs.)'],
                ['expiry', 'Expiry (YYYY-MM-DD)'],
              ].map(([field, placeholder]) => (
                <TextInput
                  key={field}
                  value={newMedicine[field as keyof typeof newMedicine]}
                  onChangeText={(value) => setNewMedicine((item) => ({ ...item, [field]: value }))}
                  placeholder={placeholder}
                  placeholderTextColor="#98A2B3"
                  keyboardType={field === 'stock' || field === 'price' ? 'numeric' : 'default'}
                  style={styles.modalInput}
                />
              ))}
              <Pressable style={styles.saveButton} onPress={addMedicine}><Text style={styles.saveButtonText}>Save medicine</Text></Pressable>
            </View>
          </ScrollView>
        </KeyboardAvoidingView>
      </Modal>

      <Modal visible={showCustomer} transparent animationType="slide" onRequestClose={() => setShowCustomer(false)}>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>Add customer</Text>
              <Pressable onPress={() => setShowCustomer(false)}><Text style={styles.modalClose}>×</Text></Pressable>
            </View>
            <TextInput
              value={newCustomer.name}
              onChangeText={(value) => setNewCustomer((item) => ({ ...item, name: value }))}
              placeholder="Customer name"
              placeholderTextColor="#98A2B3"
              style={styles.modalInput}
            />
            <TextInput
              value={newCustomer.phone}
              onChangeText={(value) => setNewCustomer((item) => ({ ...item, phone: value }))}
              placeholder="Phone number"
              placeholderTextColor="#98A2B3"
              keyboardType="phone-pad"
              style={styles.modalInput}
            />
            <TextInput
              value={newCustomer.openingBalance}
              onChangeText={(value) => setNewCustomer((item) => ({ ...item, openingBalance: value }))}
              placeholder="Opening balance (Rs.)"
              placeholderTextColor="#98A2B3"
              keyboardType="numeric"
              style={styles.modalInput}
            />
            <Pressable style={styles.saveButton} onPress={addCustomer}>
              <Text style={styles.saveButtonText}>Save customer</Text>
            </Pressable>
          </View>
        </View>
      </Modal>

      <Modal visible={showSale} transparent animationType="fade" onRequestClose={() => setShowSale(false)}>
        <View style={styles.modalBackdrop}>
          <View style={[styles.modalCard, styles.saleModal]}>
            <Text style={styles.modalTitle}>Complete bill</Text>
            <TextInput
              value={customer}
              onChangeText={(value) => {
                setCustomer(value);
                setCustomerId(null);
              }}
              placeholder="Customer name (optional)"
              placeholderTextColor="#98A2B3"
              style={styles.modalInput}
            />
            {customers.length > 0 && (
              <ScrollView style={{ maxHeight: 120, marginBottom: 8 }} showsVerticalScrollIndicator={false}>
                {customers.slice(0, 8).map((item) => (
                  <Pressable
                    key={item.id}
                    style={{
                      height: 44,
                      borderRadius: 8,
                      borderWidth: 1,
                      borderColor: customerId === item.id ? '#2475A8' : '#E4E7EC',
                      backgroundColor: customerId === item.id ? '#E8F3FF' : '#FFFFFF',
                      flexDirection: 'row',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      paddingHorizontal: 10,
                      marginBottom: 6,
                    }}
                    onPress={() => {
                      setCustomer(item.name);
                      setCustomerId(item.id);
                    }}
                  >
                    <Text style={{ color: '#101828', fontWeight: '700', fontSize: 13 }}>{item.name}</Text>
                    <Text style={{ color: '#667085', fontSize: 11 }}>Balance Rs. {item.balance}</Text>
                  </Pressable>
                ))}
              </ScrollView>
            )}
            <TextInput
              value={cashPaid}
              onChangeText={setCashPaid}
              placeholder="Cash received (Rs.)"
              placeholderTextColor="#98A2B3"
              keyboardType="numeric"
              style={styles.modalInput}
            />
            <View style={styles.checkoutSummary}>
              <Text style={styles.billLabel}>{cart.length} item(s)</Text>
              <Text style={styles.billTotal}>Rs. {cartTotal}</Text>
            </View>
            <View style={styles.checkoutSummary}>
              <Text style={styles.billLabel}>Remaining balance</Text>
              <Text style={[styles.billTotal, { color: '#D92D20', fontSize: 16 }]}>
                Rs. {Math.max(0, cartTotal - (Number(cashPaid) || 0))}
              </Text>
            </View>
            <Pressable style={styles.saveButton} onPress={completeSale}><Text style={styles.saveButtonText}>Confirm sale</Text></Pressable>
          </View>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#F7F9FC' },
  loading: { alignItems: 'center', justifyContent: 'center' },
  loadingText: { color: '#344054', fontSize: 16, fontWeight: '700' },
  scrollContent: { paddingHorizontal: 20, paddingBottom: 100 },
  fullScreen: { flex: 1, paddingHorizontal: 20, paddingBottom: 82 },
  header: { height: 82, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  welcome: { color: '#667085', fontSize: 13, marginBottom: 3 },
  storeName: { color: '#101828', fontSize: 18, fontWeight: '700' },
  avatar: { width: 42, height: 42, borderRadius: 21, backgroundColor: '#DDEAF8', alignItems: 'center', justifyContent: 'center' },
  avatarText: { color: '#2D6A9F', fontWeight: '800' },
  sectionTitle: { color: '#101828', fontSize: 17, fontWeight: '700', marginTop: 10, marginBottom: 12 },
  statsGrid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between' },
  statCard: { width: '48.5%', height: 105, borderRadius: 14, padding: 14, marginBottom: 10 },
  statTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  statIcon: { color: '#475467', fontSize: 16, fontWeight: '800' },
  statValue: { color: '#101828', fontSize: 16, fontWeight: '800' },
  statTitle: { color: '#667085', fontSize: 13, marginTop: 24 },
  sectionHeading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 12 },
  linkText: { color: '#2475A8', fontWeight: '700', fontSize: 13 },
  medicineRow: { minHeight: 76, borderRadius: 12, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', marginBottom: 8, borderWidth: 1, borderColor: '#EEF1F4' },
  medicineMain: { flex: 1, flexDirection: 'row', alignItems: 'center', minHeight: 74, paddingHorizontal: 12 },
  medicineIcon: { width: 42, height: 42, borderRadius: 10, backgroundColor: '#E8F3FF', alignItems: 'center', justifyContent: 'center', marginRight: 11 },
  medicineIconWarning: { backgroundColor: '#FFE8E6' },
  medicineIconText: { color: '#2475A8', fontWeight: '800', fontSize: 12 },
  medicineInfo: { flex: 1 },
  medicineName: { color: '#101828', fontSize: 14, fontWeight: '700', marginBottom: 5 },
  medicineMeta: { color: '#98A2B3', fontSize: 11 },
  stockArea: { alignItems: 'flex-end', marginLeft: 8 },
  stockText: { color: '#101828', fontSize: 15, fontWeight: '800' },
  lowStockText: { color: '#D92D20' },
  stockLabel: { color: '#98A2B3', fontSize: 10, marginTop: 3 },
  deleteButton: { width: 36, height: 74, alignItems: 'center', justifyContent: 'center' },
  deleteText: { color: '#D92D20', fontSize: 24 },
  alertRow: { minHeight: 62, borderRadius: 12, backgroundColor: '#FFF7E8', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, marginBottom: 8 },
  expiredRow: { backgroundColor: '#FFE8E6' },
  alertIcon: { width: 34, height: 34, borderRadius: 17, backgroundColor: '#FFFFFF', color: '#D92D20', textAlign: 'center', lineHeight: 34, fontWeight: '800', marginRight: 10 },
  alertTextWrap: { flex: 1 },
  alertName: { color: '#101828', fontSize: 14, fontWeight: '700' },
  alertMeta: { color: '#667085', fontSize: 11, marginTop: 4 },
  quickGrid: { flexDirection: 'row', gap: 10 },
  quickButton: { flex: 1, height: 82, borderRadius: 14, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#EEF1F4', alignItems: 'center', justifyContent: 'center' },
  quickIcon: { color: '#2475A8', fontSize: 20, fontWeight: '800', marginBottom: 7 },
  quickText: { color: '#344054', fontSize: 13, fontWeight: '700' },
  pageTitleRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  pageTitle: { color: '#101828', fontSize: 23, fontWeight: '800', marginBottom: 12 },
  addButton: { backgroundColor: '#2475A8', borderRadius: 9, paddingHorizontal: 14, height: 38, alignItems: 'center', justifyContent: 'center', marginBottom: 12 },
  addButtonText: { color: '#FFFFFF', fontWeight: '700' },
  searchBox: { height: 48, borderRadius: 12, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#E4E7EC', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 13, marginBottom: 12 },
  searchIcon: { color: '#667085', fontSize: 18, marginRight: 8 },
  searchInput: { flex: 1, color: '#101828', fontSize: 14 },
  inventoryList: { paddingBottom: 20 },
  emptyText: { color: '#98A2B3', textAlign: 'center', marginTop: 30 },
  billingList: { flex: 1 },
  billFooter: { height: 78, backgroundColor: '#FFFFFF', borderTopWidth: 1, borderTopColor: '#E4E7EC', flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginHorizontal: -20, paddingHorizontal: 20 },
  billLabel: { color: '#667085', fontSize: 12 },
  billTotal: { color: '#101828', fontSize: 20, fontWeight: '800', marginTop: 3 },
  completeButton: { height: 46, borderRadius: 10, backgroundColor: '#2475A8', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18 },
  disabledButton: { backgroundColor: '#A8C5D8' },
  completeButtonText: { color: '#FFFFFF', fontWeight: '800' },
  salesSummary: { height: 130, borderRadius: 16, backgroundColor: '#2475A8', padding: 18, marginBottom: 8 },
  salesLabel: { color: '#D4E8F7', fontSize: 13 },
  salesAmount: { color: '#FFFFFF', fontSize: 27, fontWeight: '800', marginTop: 7 },
  salesGrowth: { color: '#CDE7D8', fontSize: 12, marginTop: 8 },
  saleRow: { height: 68, borderRadius: 12, backgroundColor: '#FFFFFF', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, marginBottom: 8, borderWidth: 1, borderColor: '#EEF1F4' },
  saleIcon: { width: 38, height: 38, borderRadius: 19, backgroundColor: '#E8F3FF', alignItems: 'center', justifyContent: 'center', marginRight: 10 },
  saleIconText: { color: '#2475A8' },
  saleInfo: { flex: 1 },
  saleName: { color: '#101828', fontWeight: '700', fontSize: 14 },
  saleMeta: { color: '#98A2B3', fontSize: 11, marginTop: 4 },
  saleAmount: { color: '#101828', fontWeight: '800', fontSize: 13 },
  tabBar: { position: 'absolute', left: 0, right: 0, bottom: 0, height: 72, backgroundColor: '#FFFFFF', borderTopWidth: 1, borderTopColor: '#E4E7EC', flexDirection: 'row' },
  tabItem: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  tabIcon: { color: '#98A2B3', fontSize: 20, height: 24 },
  tabIconActive: { color: '#2475A8' },
  tabText: { color: '#98A2B3', fontSize: 11, marginTop: 2 },
  tabTextActive: { color: '#2475A8', fontWeight: '800' },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(16,24,40,0.38)', justifyContent: 'flex-end' },
  modalCard: { backgroundColor: '#FFFFFF', borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 20, paddingBottom: 32 },
  saleModal: { borderBottomLeftRadius: 0, borderBottomRightRadius: 0 },
  modalHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  modalTitle: { color: '#101828', fontSize: 20, fontWeight: '800', marginBottom: 12 },
  modalClose: { color: '#667085', fontSize: 28, lineHeight: 30 },
  modalInput: { height: 48, borderRadius: 10, borderWidth: 1, borderColor: '#E4E7EC', paddingHorizontal: 13, marginBottom: 10, color: '#101828' },
  saveButton: { height: 50, borderRadius: 10, backgroundColor: '#2475A8', alignItems: 'center', justifyContent: 'center', marginTop: 4 },
  saveButtonText: { color: '#FFFFFF', fontWeight: '800', fontSize: 15 },
  checkoutSummary: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginVertical: 10 },
  summaryQuickButton: { height: 86, borderRadius: 14, backgroundColor: '#2475A8', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, marginTop: 10, marginBottom: 12 },
  summaryQuickIcon: { width: 48, height: 48, borderRadius: 24, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center', marginRight: 12 },
  summaryQuickIconText: { color: '#2475A8', fontSize: 20, fontWeight: '800' },
  summaryQuickInfo: { flex: 1 },
  summaryQuickTitle: { color: '#FFFFFF', fontSize: 16, fontWeight: '800' },
  summaryQuickMeta: { color: '#D4E8F7', fontSize: 12, marginTop: 5 },
  summaryQuickArrow: { color: '#FFFFFF', fontSize: 30 },
  summaryContent: { gap: 10, paddingBottom: 20 },
  backupButton: { minHeight: 82, borderRadius: 14, backgroundColor: '#2475A8', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, marginBottom: 2 },
  backupIcon: { width: 42, height: 42, borderRadius: 21, backgroundColor: '#FFFFFF', color: '#2475A8', fontSize: 20, fontWeight: '800', textAlign: 'center', lineHeight: 42, marginRight: 12 },
  backupTextWrap: { flex: 1 },
  backupTitle: { color: '#FFFFFF', fontSize: 15, fontWeight: '800' },
  backupMeta: { color: '#D4E8F7', fontSize: 11, marginTop: 5 },
  backupArrow: { color: '#FFFFFF', fontSize: 28 },
  summaryCard: { minHeight: 112, borderRadius: 14, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#EEF1F4', flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16 },
  summaryIcon: { width: 48, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center', marginRight: 14 },
  summaryIconText: { fontSize: 17, fontWeight: '800' },
  summaryInfo: { flex: 1 },
  summaryLabel: { color: '#667085', fontSize: 13, marginBottom: 4 },
  summaryValue: { color: '#101828', fontSize: 21, fontWeight: '800' },
  summaryMeta: { color: '#98A2B3', fontSize: 12, marginTop: 5 },
});
