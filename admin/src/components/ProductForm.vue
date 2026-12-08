<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { useProductsStore } from '@/stores/products'
import { useReferencesStore } from '@/stores/references'
import { errorMessage, fieldErrors, imageSrc, productImagesApi } from '@/services/api'

// Форма создания/редактирования товара. Без id — создание, с id — редактирование.
const props = defineProps({ id: { type: [String, Number], default: null } })

const router = useRouter()
const products = useProductsStore()
const refs = useReferencesStore()

const MAX_IMAGE_BYTES = 2 * 1024 * 1024 // как на сервере
const MAX_IMAGES = 10 // как на сервере
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml']
const GENDERS = [
  { value: 'unisex', label: 'Унисекс' },
  { value: 'male', label: 'Мужской' },
  { value: 'female', label: 'Женский' }
]

// После создания товара id запоминаем: если загрузка фото не удалась, повторное
// «Сохранить» обновит этот же товар, а не создаст дубликат.
const currentId = ref(props.id ? Number(props.id) : null)
const isEdit = computed(() => currentId.value !== null)

const form = reactive({
  title: '',
  brand_id: '',
  type_id: '',
  family_id: '',
  collection_id: '',
  gender: 'unisex',
  price: '',
  volumes: '',
  release_date: '',
  description: ''
})
const errors = reactive({})
const formError = ref('')
const loading = ref(true)
const saving = ref(false)

// ----- изображения (у товара их может быть несколько, одно главное) -----
const images = ref([]) // уже сохранённые на сервере: { id, image_path, is_main }
const removedIds = ref([]) // сохранённые фото, помеченные на удаление (удалятся при «Сохранить»)
const added = ref([]) // новые файлы: { key, file, preview }
const mainKey = ref('') // выбранное главным: 'e:<id>' (сохранённое) или 'n:<key>' (новое)
let nextKey = 1

function setErrors(next) {
  Object.keys(errors).forEach((k) => delete errors[k])
  Object.assign(errors, next)
}

// Единый список для показа: сохранённые (кроме помеченных на удаление), затем новые
const gallery = computed(() => [
  ...images.value
    .filter((img) => !removedIds.value.includes(img.id))
    .map((img) => ({ key: `e:${img.id}`, src: imageSrc(img.image_path), isNew: false, id: img.id })),
  ...added.value.map((a) => ({ key: `n:${a.key}`, src: a.preview, isNew: true, id: a.key }))
])
// Если выбранное главным исчезло (удалили), главным считается первое фото
const effectiveMain = computed(() =>
  gallery.value.some((g) => g.key === mainKey.value) ? mainKey.value : (gallery.value[0]?.key ?? '')
)

function onFiles(event) {
  const files = [...(event.target.files ?? [])]
  event.target.value = '' // чтобы можно было выбрать тот же файл повторно
  const problems = []
  for (const file of files) {
    if (gallery.value.length >= MAX_IMAGES) {
      problems.push(`Можно добавить не более ${MAX_IMAGES} фото`)
      break
    }
    if (!IMAGE_TYPES.includes(file.type)) problems.push(`«${file.name}»: допустимы JPG, PNG, WebP или SVG`)
    else if (file.size > MAX_IMAGE_BYTES) problems.push(`«${file.name}»: файл больше 2 МБ`)
    else added.value.push({ key: nextKey++, file, preview: URL.createObjectURL(file) })
  }
  if (problems.length) errors.image = problems.join('. ')
  else delete errors.image
}

function removeImage(item) {
  if (item.isNew) {
    const entry = added.value.find((a) => a.key === item.id)
    if (entry) URL.revokeObjectURL(entry.preview)
    added.value = added.value.filter((a) => a.key !== item.id)
  } else {
    removedIds.value.push(item.id)
  }
}

// ----- загрузка данных -----
function fill(p) {
  form.title = p.title ?? ''
  form.brand_id = p.brand_id ?? ''
  form.type_id = p.type_id ?? ''
  form.family_id = p.family_id ?? ''
  form.collection_id = p.collection_id ?? ''
  form.gender = p.gender ?? 'unisex'
  form.price = p.price ?? ''
  form.volumes = p.volumes ?? ''
  form.release_date = p.release_date ?? ''
  form.description = p.description ?? ''
}

onMounted(async () => {
  try {
    await refs.load()
    if (isEdit.value) {
      fill(await products.getOne(currentId.value))
      images.value = await productImagesApi.list(currentId.value)
      mainKey.value = images.value.find((img) => img.is_main === 1) ? `e:${images.value.find((img) => img.is_main === 1).id}` : ''
    }
  } catch (e) {
    formError.value = errorMessage(e, 'Не удалось загрузить данные')
  } finally {
    loading.value = false
  }
})
onBeforeUnmount(() => {
  added.value.forEach((a) => URL.revokeObjectURL(a.preview))
})

// ----- валидация на клиенте (сервер проверяет то же самое повторно) -----
const normalizedPrice = () => String(form.price).trim().replace(',', '.')

function validate() {
  const e = {}
  const title = form.title.trim()
  if (!title) e.title = 'Введите название'
  else if (title.length > 255) e.title = 'Не более 255 символов'

  if (!form.brand_id) e.brand_id = 'Выберите бренд'
  if (!form.type_id) e.type_id = 'Выберите категорию'
  if (!form.family_id) e.family_id = 'Выберите семейство аромата'

  const price = normalizedPrice()
  if (price === '') e.price = 'Укажите цену'
  else if (!/^\d+(\.\d{1,2})?$/.test(price)) e.price = 'Число, не более 2 знаков после запятой'
  else if (Number(price) <= 0) e.price = 'Цена должна быть больше нуля'
  else if (Number(price) > 99999999.99) e.price = 'Слишком большая цена'

  if (form.volumes.length > 255) e.volumes = 'Не более 255 символов'
  if (form.description.length > 20000) e.description = 'Слишком длинное описание'
  if (errors.image) e.image = errors.image // ошибку выбора файла сохраняем
  return e
}

function buildPayload() {
  const num = (v) => (v === '' || v === null ? null : Number(v))
  return {
    title: form.title.trim(),
    brand_id: Number(form.brand_id),
    type_id: Number(form.type_id),
    family_id: Number(form.family_id),
    collection_id: num(form.collection_id),
    gender: form.gender,
    price: Number(normalizedPrice()).toFixed(2),
    volumes: form.volumes.trim() || null,
    release_date: form.release_date || null,
    description: form.description.trim() || null
  }
}

// Применяет изменения фото. Каждая успешная операция сразу отражается в состоянии формы,
// поэтому при сбое посередине повторное «Сохранить» продолжит с того места, где остановились.
async function syncImages() {
  const productId = currentId.value
  const main = effectiveMain.value
  const originalMainId = images.value.find((img) => img.is_main === 1)?.id ?? null

  // 1) удаляем помеченные
  for (const imageId of [...removedIds.value]) {
    await productImagesApi.remove(productId, imageId)
    images.value = images.value.filter((img) => img.id !== imageId)
    removedIds.value = removedIds.value.filter((id) => id !== imageId)
  }

  // 2) загружаем новые; выбранное главным среди новых отправляем с is_main
  for (const entry of [...added.value]) {
    const isMain = `n:${entry.key}` === main
    const saved = await productImagesApi.upload(productId, entry.file, { main: isMain })
    if (saved.is_main === 1) images.value = images.value.map((img) => ({ ...img, is_main: 0 }))
    images.value.push(saved)
    if (isMain) mainKey.value = `e:${saved.id}`
    URL.revokeObjectURL(entry.preview)
    added.value = added.value.filter((a) => a.key !== entry.key)
  }

  // 3) главное среди сохранённых сменилось
  if (main.startsWith('e:')) {
    const id = Number(main.slice(2))
    if (id !== originalMainId && images.value.some((img) => img.id === id)) {
      await productImagesApi.setMain(productId, id)
      images.value = images.value.map((img) => ({ ...img, is_main: img.id === id ? 1 : 0 }))
    }
  }
}

async function submit() {
  formError.value = ''
  setErrors(validate())
  if (Object.keys(errors).length) return

  saving.value = true
  try {
    // 1) данные товара
    try {
      if (isEdit.value) {
        await products.update(currentId.value, buildPayload())
      } else {
        const item = await products.create(buildPayload())
        currentId.value = item.id
      }
    } catch (e) {
      setErrors(fieldErrors(e)) // 422: ошибки по полям от сервера
      formError.value = errorMessage(e, 'Не удалось сохранить товар')
      return
    }

    // 2) фото
    try {
      await syncImages()
    } catch (e) {
      products.invalidate()
      formError.value = `Товар сохранён, но фото обновлены не полностью: ${errorMessage(e, 'ошибка загрузки')}`
      return
    }

    products.invalidate() // фото изменились — закешированный список устарел
    router.push({ name: 'products' })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <p v-if="loading" class="state">Загрузка…</p>
  <form v-else class="card form" novalidate @submit.prevent="submit">
    <p v-if="formError" class="alert">{{ formError }}</p>

    <div class="form-grid">
      <label class="field field--wide">
        <span>Название *</span>
        <input v-model="form.title" class="input" :class="{ 'input--invalid': errors.title }" maxlength="255" />
        <small v-if="errors.title" class="field__error">{{ errors.title }}</small>
      </label>

      <label class="field">
        <span>Бренд *</span>
        <select v-model="form.brand_id" class="input" :class="{ 'input--invalid': errors.brand_id }">
          <option value="">Выберите бренд</option>
          <option v-for="b in refs.brands" :key="b.id" :value="b.id">{{ b.name }}</option>
        </select>
        <small v-if="errors.brand_id" class="field__error">{{ errors.brand_id }}</small>
      </label>

      <label class="field">
        <span>Категория *</span>
        <select v-model="form.type_id" class="input" :class="{ 'input--invalid': errors.type_id }">
          <option value="">Выберите категорию</option>
          <option v-for="c in refs.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
        <small v-if="errors.type_id" class="field__error">{{ errors.type_id }}</small>
      </label>

      <label class="field">
        <span>Семейство аромата *</span>
        <select v-model="form.family_id" class="input" :class="{ 'input--invalid': errors.family_id }">
          <option value="">Выберите семейство</option>
          <option v-for="f in refs.families" :key="f.id" :value="f.id">{{ f.name }}</option>
        </select>
        <small v-if="errors.family_id" class="field__error">{{ errors.family_id }}</small>
      </label>

      <label class="field">
        <span>Коллекция</span>
        <select v-model="form.collection_id" class="input">
          <option value="">Не указана</option>
          <option v-for="c in refs.collections" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </label>

      <label class="field">
        <span>Пол</span>
        <select v-model="form.gender" class="input" :class="{ 'input--invalid': errors.gender }">
          <option v-for="g in GENDERS" :key="g.value" :value="g.value">{{ g.label }}</option>
        </select>
        <small v-if="errors.gender" class="field__error">{{ errors.gender }}</small>
      </label>

      <label class="field">
        <span>Цена *</span>
        <input v-model="form.price" class="input" :class="{ 'input--invalid': errors.price }" inputmode="decimal" placeholder="0.00" />
        <small v-if="errors.price" class="field__error">{{ errors.price }}</small>
      </label>

      <label class="field">
        <span>Объёмы</span>
        <input v-model="form.volumes" class="input" :class="{ 'input--invalid': errors.volumes }" maxlength="255" placeholder="100 ml" />
        <small v-if="errors.volumes" class="field__error">{{ errors.volumes }}</small>
      </label>

      <label class="field">
        <span>Дата выпуска</span>
        <input v-model="form.release_date" class="input" :class="{ 'input--invalid': errors.release_date }" type="date" />
        <small v-if="errors.release_date" class="field__error">{{ errors.release_date }}</small>
      </label>

      <label class="field field--wide">
        <span>Описание</span>
        <textarea v-model="form.description" class="input" :class="{ 'input--invalid': errors.description }"></textarea>
        <small v-if="errors.description" class="field__error">{{ errors.description }}</small>
      </label>

      <div class="field field--wide">
        <span>Фото (JPG, PNG, WebP или SVG, до 2 МБ, не более {{ MAX_IMAGES }})</span>
        <div class="gallery">
          <figure v-for="item in gallery" :key="item.key" class="gallery__item" :class="{ 'gallery__item--main': item.key === effectiveMain }">
            <img class="gallery__img" :src="item.src" alt="Фото товара" />
            <span v-if="item.key === effectiveMain" class="badge">Главное</span>
            <button v-else type="button" class="btn btn--ghost btn--sm" @click="mainKey = item.key">Сделать главным</button>
            <button type="button" class="btn btn--danger btn--sm" @click="removeImage(item)">{{ item.isNew ? 'Убрать' : 'Удалить' }}</button>
          </figure>
          <p v-if="!gallery.length" class="muted">Фото нет — на сайте будет заглушка</p>
        </div>
        <input type="file" multiple accept="image/jpeg,image/png,image/webp,image/svg+xml,.svg" :disabled="gallery.length >= MAX_IMAGES" @change="onFiles" />
        <small v-if="errors.image" class="field__error">{{ errors.image }}</small>
      </div>
    </div>

    <div class="form__actions">
      <button class="btn" type="submit" :disabled="saving">{{ saving ? 'Сохранение…' : 'Сохранить' }}</button>
      <RouterLink class="btn btn--ghost" :to="{ name: 'products' }">Отмена</RouterLink>
    </div>
  </form>
</template>
