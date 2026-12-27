import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  stages: [
    { duration: '30s', target: 20 }, // صعود تدريجي لـ 20 مستخدم
    { duration: '1m', target: 50 },  // ثبات على 50 مستخدم لمدة دقيقة
    { duration: '30s', target: 0 },  // هبوط تدريجي
  ],
};

const BASE_URL = 'http://127.0.0.1:8000/api'; // عدل الرابط حسب الـ Base URL تبع مشروعك

export default function () {
  // 1. اختبار جلب المنتجات
  let resProducts = http.get(`${BASE_URL}/products`);
  check(resProducts, {
    'products status is 200': (r) => r.status === 200,
  });

  sleep(1);

  // 2. اختبار تسجيل الدخول (باستخدام أحد المستخدمين اللي أنشأناهم)
  let loginPayload = JSON.stringify({
    email: 'user2@example.com',
    password: '123456',
  });

  let params = {
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    },
  };

  let resLogin = http.post(`${BASE_URL}/login`, loginPayload, params);
  check(resLogin, {
    'login status is 200 or 201': (r) => r.status === 200 || r.status === 201,
  });

  sleep(1);
}