import sys
path = 'web/app/components/admin/tabs/TeamsTab.vue'
with open(path, 'r', encoding='utf-8') as f:
    lines = f.readlines()
# Fix line 329 (index 328)
lines[328] = "    '✨', '❤️', '🔥', '🚀', '🌈', '💡', '🎬', '🌟', '🎵', '☀️'\n"
with open(path, 'w', encoding='utf-8', newline='') as f:
    f.writelines(lines)
