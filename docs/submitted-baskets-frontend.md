# لیست سبدهای ثبت‌شده در Next.js و Tailwind CSS

`GET /api/baskets/submitted` سبدهای حذف‌نشده با وضعیت `submitted` را به ترتیب نزولی `id` برمی‌گرداند. دسترسی با توکن کاربر فعال و مجوز `baskets.submitted` است. کاربر دارای مجوز می‌تواند سبدهای کاربران مختلف را ببیند.

```http
GET /api/baskets/submitted?code=00125&user_id=42&per_page=15&page=1
Accept: application/json
Authorization: Bearer {accessToken}
```

| پارامتر اختیاری | مقدار | رفتار |
|---|---|---|
| `code` | رشته غیرخالی تا ۲۵۵ کاراکتر | تطابق کامل. صفرهای ابتدای کد را حفظ کنید. |
| `user_id` | عدد صحیح مثبت | تطابق با شناسه کاربر |
| `per_page` | عدد صحیح از ۱ تا ۱۰۰ | پیش‌فرض ۱۵ |
| `page` | عدد صحیح مثبت | پیش‌فرض ۱ |

هر دو فیلتر هم‌زمان قابل استفاده‌اند. پارامتر فیلتر خالی را از query حذف کنید. وضعیت از سمت API تعیین می‌شود و در فرم جست‌وجو ورودی جداگانه ندارد.

## قرارداد پاسخ

- `data` آرایه سبدهاست. هر سبد `id`، `code`، `user_id`، `status`، `description` و `user` دارد.
- `user` شامل `id`، `name`، `email`، `mobile`، `national_code`، `stations` و `is_active` است. برای کاربر حذف‌شده مقدار `user` برابر `null` است و `user_id` در ردیف قابل نمایش است.
- `description` دادهٔ JSON ذخیره‌شده برای سبد است و می‌تواند `null` باشد. برای نمایش جزئیات، ساختار آن را قبل از خواندن بررسی کنید.
- `links` شامل `first`، `last`، `prev` و `next` است. مقدار `null` برای `prev` یا `next` یعنی پیمایش در آن جهت ممکن نیست. لینک‌ها فیلترها را حفظ می‌کنند.
- از `meta.current_page`، `meta.last_page`، `meta.per_page` و `meta.total` برای نمایش وضعیت صفحه‌بندی استفاده کنید.
- نتیجهٔ خالی با HTTP `200`، آرایهٔ `data: []` و `meta.total: 0` برمی‌گردد. درخواست صفحه‌ای بعد از آخرین صفحه هم می‌تواند `data: []` برگرداند و `meta.total` همچنان بزرگ‌تر از صفر باشد.

| HTTP | رفتار رابط |
|---|---|
| `401` | وضعیت ورود کاربر را بررسی کنید. |
| `403` | پیام «دسترسی به لیست سبدهای ثبت‌شده را ندارید.» نمایش دهید. |
| `422` | پیام‌های `errors.<field>` را کنار ورودی مربوطه نمایش دهید. |

## دریافت داده در Next.js

در مثال زیر `apiOrigin` نشانی بک‌اند بدون بخش `/api` است. توکن را از سازوکار فعلی ورود فرانت دریافت کنید. TypeScript فقط فیلدهای مصرف‌شده در این صفحه را مدل می‌کند.

```ts
export type BasketFilters = {
  code?: string;
  user_id?: number;
  per_page?: number;
  page?: number;
};

type BasketRow = {
  id: number;
  code: string;
  user_id: number;
  status: "submitted";
  description: unknown;
  user: { id: number; name: string | null } | null;
};

export type SubmittedBasketsPage = {
  data: BasketRow[];
  links: { first: string; last: string; prev: string | null; next: string | null };
  meta: { current_page: number; last_page: number; per_page: number; total: number };
};

export async function fetchSubmittedBaskets(
  apiOrigin: string,
  accessToken: string,
  filters: BasketFilters = {},
  signal?: AbortSignal,
) {
  const url = new URL("/api/baskets/submitted", apiOrigin);
  const code = filters.code?.trim();
  if (code) url.searchParams.set("code", code);
  if (filters.user_id !== undefined) {
    url.searchParams.set("user_id", String(filters.user_id));
  }
  url.searchParams.set("page", String(filters.page ?? 1));
  url.searchParams.set("per_page", String(filters.per_page ?? 15));

  const response = await fetch(url, {
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
    cache: "no-store",
    signal,
  });

  if (!response.ok) {
    const error: { message?: string; errors?: Record<string, string[]> } | null =
      await response.json().catch(() => null);
    return { ok: false as const, status: response.status, error };
  }

  return { ok: true as const, page: (await response.json()) as SubmittedBasketsPage };
}
```

ورودی «کد سبد» را از نوع متن بگیرید. اگر «شناسه کاربر» خالی است، `user_id` را `undefined` بفرستید. با ثبت فیلترها یا تغییر تعداد ردیف، `page` را روی ۱ بگذارید. هنگام تغییر صفحه، همان فیلترها را همراه شمارهٔ صفحهٔ جدید ارسال کنید. برای درخواست‌های سمت کاربر، در صورت تغییر فیلتر یا صفحه از `AbortController` برای لغو درخواست قبلی استفاده کنید.

## نمونه نمایش با Tailwind CSS

نمونه زیر بخش نمایش نتیجهٔ موفق در کامپوننت صفحه است. فرم فیلتر و وضعیت بارگذاری را به state یا پارامترهای URL صفحه متصل کنید.

```tsx
<section dir="rtl" aria-label="سبدهای ثبت‌شده">
  {result.data.length === 0 ? (
    <p className="rounded-lg border p-4 text-sm text-slate-600">
      {result.meta.total === 0 ? "سبدی پیدا نشد." : "این صفحه ردیفی ندارد."}
    </p>
  ) : (
    <div className="overflow-x-auto rounded-lg border">
      <table className="w-full text-right text-sm">
        <thead className="bg-slate-50 text-slate-700">
          <tr>
            <th scope="col" className="px-4 py-3">کد سبد</th>
            <th scope="col" className="px-4 py-3">کاربر</th>
          </tr>
        </thead>
        <tbody className="divide-y">
          {result.data.map((basket) => (
            <tr key={basket.id}>
              <td className="px-4 py-3"><bdi>{basket.code}</bdi></td>
              <td className="px-4 py-3">{basket.user?.name ?? basket.user_id}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )}

  <nav aria-label="صفحه‌بندی سبدها" className="mt-4 flex flex-wrap items-center gap-3 text-sm">
    <button
      type="button"
      className="rounded-md border px-3 py-2 disabled:opacity-50"
      disabled={!result.links.prev}
      onClick={() => setPage(result.meta.current_page - 1)}
    >
      قبلی
    </button>
    <span>صفحه {result.meta.current_page} از {result.meta.last_page}</span>
    <button
      type="button"
      className="rounded-md border px-3 py-2 disabled:opacity-50"
      disabled={!result.links.next}
      onClick={() => setPage(result.meta.current_page + 1)}
    >
      بعدی
    </button>
  </nav>
</section>
```

در نمونهٔ JSX، `result` مقدار `page` در پاسخ موفق تابع دریافت داده و `setPage` تابع تغییر شماره صفحه است. اگر شماره صفحه از آخرین صفحه بیشتر است، می‌توانید آن را با `meta.last_page` اصلاح و دوباره درخواست کنید.
