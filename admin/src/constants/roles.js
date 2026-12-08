// Роли пользователей (ПР11). Значения совпадают с enum users.role в БД.
export const ROLES = [
  { value: 'admin', label: 'Администратор', description: 'Каталог, пользователи и роли, журнал действий' },
  { value: 'editor', label: 'Редактор', description: 'Управляет каталогом: товары, бренды, категории, семейства, коллекции' },
  { value: 'user', label: 'Пользователь', description: 'Только публичная часть сайта, в админ-панель не входит' }
]

export const roleLabel = (role) => ROLES.find((r) => r.value === role)?.label ?? role ?? '—'
