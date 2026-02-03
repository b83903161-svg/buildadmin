<template>
    <el-container class="layout-container">
        <!-- 移动端菜单 -->
        <MobileMenu />
        
        <!-- 桌面端侧边栏 -->
        <Aside v-if="!isMobile" />
        
        <el-container class="content-wrapper" :class="{ 'mobile-content': isMobile }">
            <Header />
            <Main />
        </el-container>
    </el-container>
    <CloseFullScreen v-if="navTabs.state.tabFullScreen" />
</template>

<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'
import Aside from '/@/layouts/backend/components/aside.vue'
import Header from '/@/layouts/backend/components/header.vue'
import Main from '/@/layouts/backend/router-view/main.vue'
import CloseFullScreen from '/@/layouts/backend/components/closeFullScreen.vue'
import MobileMenu from '/@/layouts/backend/components/mobileMenu.vue'
import { useNavTabs } from '/@/stores/navTabs'

const navTabs = useNavTabs()
const isMobile = ref(false)

const checkDevice = () => {
    isMobile.value = window.innerWidth < 1024
}

onMounted(() => {
    checkDevice()
    window.addEventListener('resize', checkDevice)
})

onUnmounted(() => {
    window.removeEventListener('resize', checkDevice)
})
</script>

<style scoped lang="scss">
.layout-container {
    height: 100%;
    width: 100%;
}

.content-wrapper {
    flex-direction: column;
    width: 100%;
    height: 100%;
    
    &.mobile-content {
        margin-left: 0;
        padding-top: 60px; // 为移动端菜单按钮留出空间
    }
}

@media screen and (max-width: 1024px) {
    .layout-container {
        :deep(.layout-aside-Default),
        :deep(.layout-aside-Classic),
        :deep(.layout-aside-Double) {
            display: none;
        }
    }
}
</style>
