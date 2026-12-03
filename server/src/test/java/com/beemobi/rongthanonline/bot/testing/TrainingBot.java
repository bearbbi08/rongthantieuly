package com.beemobi.rongthanonline.bot.testing;

import com.beemobi.rongthanonline.bot.boss.Boss;
import com.beemobi.rongthanonline.bot.disciple.Disciple;
import com.beemobi.rongthanonline.bot.disciple.DiscipleStatus;
import com.beemobi.rongthanonline.data.DiscipleData;
import com.beemobi.rongthanonline.entity.Entity;
import com.beemobi.rongthanonline.entity.monster.Monster;
import com.beemobi.rongthanonline.entity.monster.MonsterManager;
import com.beemobi.rongthanonline.entity.monster.pet.Pet;
import com.beemobi.rongthanonline.entity.player.Player;
import com.beemobi.rongthanonline.item.Item;
import com.beemobi.rongthanonline.item.ItemActionName;
import com.beemobi.rongthanonline.item.ItemManager;
import com.beemobi.rongthanonline.item.ItemMap;
import com.beemobi.rongthanonline.item.ItemName;
import com.beemobi.rongthanonline.item.ItemTemplate;
import com.beemobi.rongthanonline.item.ItemType;
import com.beemobi.rongthanonline.map.Map;
import com.beemobi.rongthanonline.map.MapManager;
import com.beemobi.rongthanonline.map.MapType;
import com.beemobi.rongthanonline.map.Zone;
import com.beemobi.rongthanonline.model.PointWeeklyType;
import com.beemobi.rongthanonline.network.Message;
import com.beemobi.rongthanonline.network.Session;
import com.beemobi.rongthanonline.network.SessionManager;
import com.beemobi.rongthanonline.npc.Npc;
import com.beemobi.rongthanonline.npc.NpcTaskController;
import com.beemobi.rongthanonline.server.Server;
import com.beemobi.rongthanonline.server.ServerMaintenance;
import com.beemobi.rongthanonline.service.Service;
import com.beemobi.rongthanonline.skill.Skill;
import com.beemobi.rongthanonline.skill.SkillManager;
import com.beemobi.rongthanonline.skill.SkillName;
import com.beemobi.rongthanonline.task.Task;
import com.beemobi.rongthanonline.task.TaskManager;
import com.beemobi.rongthanonline.task.TaskStepTemplate;
import com.beemobi.rongthanonline.task.TaskStepType;
import com.beemobi.rongthanonline.upgrade.EquipCrafting3x;
import com.beemobi.rongthanonline.upgrade.UpgradeItem;
import com.beemobi.rongthanonline.upgrade.UpgradeManager;
import com.beemobi.rongthanonline.upgrade.UpgradeType;
import com.beemobi.rongthanonline.util.Utils;
import org.apache.log4j.Logger;

import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.Socket;
import java.nio.ByteBuffer;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.TreeMap;
import java.util.concurrent.ThreadLocalRandom;
import java.util.concurrent.locks.ReentrantLock;

final class TrainingBot extends Player {
    private static final Logger LOG = Logger.getLogger(TrainingBot.class);
    private static final List<String> CHAT = List.of("Mình đang luyện chiêu ở khu này.",
            "Vừa xong một lượt luyện tập!", "Mình qua khu khác làm nhiệm vụ đây.",
            "Ai đang luyện cấp ở gần đây không?");
    private static final int MAX_RUNTIME_ID = 199_999_999;

    final BotManager.Config config;
    private volatile boolean stopped;
    private volatile BotManager.RuntimeState state;
    private long nextTick;
    private long nextHeal;
    private long nextUpgrade;
    private long nextTravel;
    private long nextChat;
    private long lastErrorLog;
    private int equippedTier = -1;
    private boolean crafted;
    private String action = "Đang vào game";

    TrainingBot(BotManager.Config config) {
        this.config = config;
        if (config.id() < 1 || config.id() > MAX_RUNTIME_ID || config.planet() < 0 || config.planet() > 2) {
            throw new IllegalArgumentException("ID hoặc hành tinh của bot không hợp lệ");
        }
        id = 1_800_000_000 + config.id();
        name = "[BOT] " + config.name();
        gender = config.planet();
        server = Server.ID;
        limitLevel = Math.min(Server.MAX_LEVEL, Server.getInstance().levels.size() - 1);
        level = Math.min(limitLevel, Math.max(1, config.startLevel()));
        power = Server.getInstance().levels.get(level).power;
        potential = Math.max(1, power / 3);
        pointSkill = level;
        baseDamage = 10;
        baseHp = baseMp = baseConstitution = 5;
        ruby = 25;
        xuKhoa = 10_000L;
        lockMove = new ReentrantLock();
        itemsBody = new Item[DEFAULT_BODY];
        itemsBag = new Item[DEFAULT_BAG];
        itemsBox = new Item[DEFAULT_BOX];
        itemsOther = new Item[DEFAULT_BODY];
        itemsPet = new Item[DEFAULT_BODY];
        intrinsics = new TreeMap<>();
        achievements = new HashMap<>();
        friends = new ArrayList<>();
        enemies = new ArrayList<>();
        skills = SkillManager.getInstance().createSkillsByGender(gender);
        if (skills.size() < 3 || skills.stream().anyMatch(skill -> skill.template == null)) {
            throw new IllegalStateException("Thiếu dữ liệu kỹ năng hành tinh");
        }
        mySkill = skills.get(0);
        mySkill.level = 1;
        keysSkill = new Skill[10];
        keysSkill[0] = mySkill;
        npcTaskController = new NpcTaskController(this);
        taskMain = new Task();
        taskMain.template = TaskManager.getInstance().taskTemplates.get(config.startTask());
        if (taskMain.template == null) {
            throw new IllegalArgumentException("Không tìm thấy nhiệm vụ khởi đầu #" + config.startTask());
        }
        isBlockStrangers = true;
        try {
            session = new BotSession(this);
        } catch (IOException failure) {
            throw new IllegalStateException("Không tạo được phiên cục bộ cho bot", failure);
        }
        service = new Service(this) {
            @Override
            public void setMapInfo() {
                // This actor has no client session. The zone broadcasts its public avatar.
            }
        };
        refreshInfo();
        refreshPart();
        hp = maxHp;
        mp = maxMp;
        nextChat = System.currentTimeMillis() + chatDelay();
        state = snapshot();
    }

    synchronized boolean spawn() {
        TaskStepTemplate first = step();
        int firstMap = first == null ? 0 : Math.max(0, first.mapId);
        Map map = map(config.mapId() >= 0 ? config.mapId() : firstMap);
        Zone destination = chooseZone(map);
        if (destination == null) {
            return false;
        }
        teleport(destination, true);
        state = snapshot();
        return zone == destination;
    }

    synchronized void stopBot() {
        stopped = true;
        isLogout = true;
        if (zone != null) {
            zone.leave(this);
        }
        if (disciple != null && disciple.zone != null) {
            disciple.zone.leave(disciple);
        }
        if (pet != null && pet.zone != null) {
            pet.zone.leave(pet);
        }
    }

    @Override
    public synchronized void update() {
        long now = System.currentTimeMillis();
        if (stopped || zone == null || Thread.currentThread() != zone || now < nextTick
                || ServerMaintenance.getInstance().isRunning) {
            return;
        }
        nextTick = now + 350;
        try {
            tick(now);
        } catch (RuntimeException failure) {
            action = "Lỗi: " + failure.getClass().getSimpleName();
            if (now - lastErrorLog >= 30_000) {
                lastErrorLog = now;
                LOG.error("Bot #" + config.id() + " map=" + mapId + " task=" + taskLabel(), failure);
            }
            nextTick = now + 3_000;
        } finally {
            state = snapshot();
        }
    }

    private void tick(long now) {
        if (isDead()) {
            action = "Chờ hồi sinh";
            if (now - timeDie >= 5_000) {
                ruby = Math.max(1, ruby);
                wakeUpFromDead();
            }
            return;
        }
        updateEffect();
        if (now >= nextHeal && (hp < maxHp / 2 || mp < maxMp / 3)) {
            nextHeal = now + 4_000;
            doUseBean();
            if (hp < maxHp / 2 || mp < maxMp / 3) {
                recovery(RECOVERY_ALL, 65, true);
            }
        }
        if (config.chatEnabled() && now >= nextChat) {
            nextChat = now + chatDelay();
            if (zone.getPlayers(Zone.TYPE_PLAYER).stream()
                    .anyMatch(player -> player.session != null && !(player instanceof TrainingBot))) {
                chat(CHAT.get(ThreadLocalRandom.current().nextInt(CHAT.size())));
            }
        }
        if (now >= nextUpgrade) {
            nextUpgrade = now + 6_000;
            develop();
        }
        TaskStepTemplate objective = step();
        if (objective != null && doTask(objective, now)) {
            return;
        }
        train(now, objective);
    }

    private boolean doTask(TaskStepTemplate task, long now) {
        switch (task.type) {
            case OPEN_NPC:
                if (task.mapId >= 0 && mapId != task.mapId) {
                    return travel(map(task.mapId), now);
                }
                int npcId = task.npcId >= 0 ? task.npcId : taskMain.template.fromNpcId;
                Npc npc = zone.getNpcs().stream().filter(candidate -> candidate.template.id == npcId)
                        .findFirst().orElse(null);
                if (npc != null) {
                    action = "Gặp NPC: " + task.name;
                    if (approach(npc.x, npc.y, 70)) {
                        npcTaskController.confirmMenu(npc, npcId, 0);
                        nextTick = now + 850;
                    }
                    return true;
                }
                action = "Chờ NPC: " + task.name;
                return true;
            case KILL_MONSTER:
            case PICK_ITEM:
                Map destination = task.mapId >= 0 ? map(task.mapId) : null;
                if (destination != null && destination.template.id != mapId) {
                    boolean levelReady = destination.template.monsters.stream().anyMatch(monster ->
                            (task.monsterId < 0 || monster.template.id == task.monsterId) && suitable(monster, true));
                    return levelReady && travel(destination, now);
                }
                if (task.type == TaskStepType.PICK_ITEM && pick(task.itemId)) {
                    return true;
                }
                return fight(findMonster(task.monsterId, true), now);
            case KILL_BOSS:
                if (task.bossId >= 0) {
                    Boss boss = findBoss(task.bossId);
                    if (boss != null) {
                        return fight(boss, now);
                    }
                    if (boss == null && now >= nextTravel) {
                        Zone target = findBossZone(task.bossId);
                        if (target != null && target != zone) {
                            return travel(target, now);
                        }
                    }
                }
                return false;
            case GO_MAP:
                if (task.mapId < 0) {
                    return false;
                }
                if (mapId != task.mapId) {
                    return travel(map(task.mapId), now);
                }
                nextTaskIndex();
                return true;
            case OTHER:
                return doTrainingStep();
            default:
                return false;
        }
    }

    private boolean doTrainingStep() {
        int task = taskMain.template.id;
        int index = taskMain.index;
        if (task == 1 && index == 1) {
            upgradeSkill(mySkill);
        } else if (task == 1 && index == 2) {
            spendPotential(0);
        } else if (task == 1 && index == 3) {
            useBagItem(gender * 4);
        } else if (task == 2 && index == 1) {
            useBagItem(ItemName.COM_NAM);
        } else if (task == 7 && index >= 1 && index <= 8) {
            enhance(index - 1);
        } else if (task == 12 && index == 2 && level >= 30) {
            craft();
        } else {
            // The engine itself advances the level checks in tasks 3, 5 and 10.
            upPower(0);
            return false;
        }
        return taskMain.template.id != task || taskMain.index != index;
    }

    private void train(long now, TaskStepTemplate objective) {
        if (fight(findMonster(-1, false), now) || fight(findBoss(-1), now)) {
            return;
        }
        if (now < nextTravel) {
            return;
        }
        Map best = null;
        int difference = Integer.MAX_VALUE;
        for (Map candidate : MapManager.getInstance().maps.values()) {
            if (candidate == zone.map || !allowed(candidate)) {
                continue;
            }
            for (Monster monster : candidate.template.monsters) {
                if (suitable(monster, false)) {
                    int distance = Math.abs(level - monster.level);
                    if (distance < difference) {
                        difference = distance;
                        best = candidate;
                    }
                }
            }
        }
        if (!travel(best, now)) {
            nextTravel = now + 5_000;
            action = objective == null ? "Chờ mục tiêu phù hợp" : "Chờ: " + objective.name;
        }
    }

    private Monster findMonster(int templateId, boolean taskTarget) {
        return zone.getMonsters().stream()
                .filter(monster -> !monster.isDead() && monster.zone == zone
                        && (templateId < 0 || monster.template.id == templateId) && suitable(monster, taskTarget))
                .min(Comparator.comparingInt(monster -> distance(monster.x, monster.y)))
                .orElse(null);
    }

    private boolean suitable(Monster monster, boolean taskTarget) {
        return monster.template != null && !monster.isPet()
                && monster.level <= level + (taskTarget ? 6 : 3)
                && (taskTarget || monster.level >= level - 8 && monster.template.id != 0 && monster.template.id != 34);
    }

    private Boss findBoss(int templateId) {
        return zone.getPlayers(Zone.TYPE_BOSS).stream().filter(Boss.class::isInstance).map(Boss.class::cast)
                .filter(boss -> boss.zone == zone && bossReady(boss, templateId))
                .min(Comparator.comparingInt(boss -> distance(boss.x, boss.y))).orElse(null);
    }

    private boolean bossReady(Boss boss, int templateId) {
        return !boss.isDead() && boss.typePk == TYPE_PK_BOSS
                && (templateId < 0 ? boss.level >= level - 8 : boss.template.id == templateId)
                && boss.level <= level + 3
                && boss.maxHp <= Math.max(2_000, damage * 100L);
    }

    private Zone findBossZone(int templateId) {
        for (Map candidate : MapManager.getInstance().maps.values()) {
            Zone target = chooseZone(candidate, templateId);
            if (target != null) {
                return target;
            }
        }
        return null;
    }

    private boolean fight(Entity target, long now) {
        if (target == null || target.isDead() || target.zone != zone) {
            return false;
        }
        action = "Đánh " + (target instanceof Monster monster ? monster.template.name : ((Boss) target).name);
        Skill shortRange = skills.get(0);
        Skill longRange = skills.get(2);
        boolean ranged = longRange.level > 0 && level >= longRange.template.levelRequire[0]
                && distance(target.x, target.y) > Math.max(25, shortRange.getDx())
                && usable(longRange, now);
        Skill selected = ranged ? longRange : shortRange;
        if (!approach(target.x, target.y, Math.max(25, selected.getDx()))) {
            return true;
        }
        if (!usable(selected, now) || !isCanAttackEntityWithSkill(target, selected)) {
            return true;
        }
        useSkill(selected, target);
        if (skillUseId == selected.template.id && target.zone == zone && !target.isDead()) {
            byte[] hit = ByteBuffer.allocate(5).put((byte) (target.isMonster() ? 1 : 0)).putInt(target.id).array();
            long before = power;
            withMessage(hit, this::attack);
            TaskStepTemplate objective = step();
            boolean questKill = objective != null && (objective.type == TaskStepType.KILL_MONSTER
                    || objective.type == TaskStepType.PICK_ITEM);
            if (disciple != null && disciple.zone == zone && !disciple.isDead() && target.isMonster()) {
                if (power > before) {
                    disciple.upPower(Math.max(1, (power - before) / 5));
                }
                if (!questKill && !target.isDead()) {
                    disciple.attack(target);
                }
            }
        }
        return true;
    }

    private boolean usable(Skill skill, long now) {
        return skill.level > 0 && now >= skill.timeCanUse && mp >= getManaUseSkill(skill);
    }

    private boolean pick(int templateId) {
        if (templateId < 0) {
            return false;
        }
        ItemMap item = zone.getItemMaps().stream().filter(candidate -> !candidate.isPickedUp
                && candidate.playerId == id && candidate.template.id == templateId).findFirst().orElse(null);
        if (item == null) {
            return false;
        }
        action = "Nhặt " + item.template.name;
        if (approach(item.x, item.y, 55)) {
            pickItem(item);
        }
        return true;
    }

    private boolean approach(int x, int y, int reach) {
        if (distance(x, y) <= reach) {
            return true;
        }
        int delta = x - this.x;
        int nextX = Math.max(10, Math.min(zone.map.template.width - 10, this.x + Math.max(-90, Math.min(90, delta))));
        int nextY = zone.map.getYSd(nextX);
        if (Math.abs(x - nextX) <= reach && Math.abs(y - nextY) > reach) {
            nextY = Math.max(0, Math.min(zone.map.template.height - 10, y));
        }
        byte[] position = ByteBuffer.allocate(4).putShort((short) nextX).putShort((short) nextY).array();
        withMessage(position, this::move);
        return false;
    }

    private int distance(int x, int y) {
        return Math.abs(x - this.x) + Math.abs(y - this.y);
    }

    private Map map(int id) {
        return MapManager.getInstance().maps.get(id);
    }

    private boolean allowed(Map map) {
        return map != null && map.template.type == MapType.ONLINE && !map.isExpansion() && !map.isFlagWar()
                && !map.isSurvival() && !map.isDragonBallNamek() && !map.isCantChangeArea()
                && isCanJoinMap(map);
    }

    private Zone chooseZone(Map map) {
        return chooseZone(map, -1);
    }

    private Zone chooseZone(Map map, int requiredBoss) {
        if (!allowed(map)) {
            return null;
        }
        map.lock.readLock().lock();
        try {
            Zone selected = null;
            int fewest = Math.max(1, map.template.maxPlayer);
            for (Zone area : map.zones) {
                if (!area.isRunning) {
                    continue;
                }
                int count = area.getPlayers(Zone.TYPE_PLAYER).size();
                if (count < fewest && (requiredBoss < 0 || area.getPlayers(Zone.TYPE_BOSS).stream()
                        .anyMatch(player -> player instanceof Boss boss && boss.zone == area && bossReady(boss, requiredBoss)))) {
                    selected = area;
                    fewest = count;
                }
            }
            return selected;
        } finally {
            map.lock.readLock().unlock();
        }
    }

    private boolean travel(Map map, long now) {
        return travel(chooseZone(map), now);
    }

    private boolean travel(Zone target, long now) {
        if (target == null || target == zone) {
            return false;
        }
        if (now >= nextTravel) {
            nextTravel = now + 2_500;
            action = "Di chuyển: " + target.map.template.name;
            teleport(target, true);
        }
        return true;
    }

    private void develop() {
        if (taskMain != null && (taskMain.template.id == 0 || taskMain.template.id == 1 && taskMain.index <= 3)) {
            return;
        }
        Skill ranged = skills.get(2);
        if (pointSkill > 0) {
            Skill melee = skills.get(0);
            upgradeSkill(ranged.level < melee.level && level >= ranged.template.levelRequire[0] ? ranged : melee);
        }
        int index = baseHp < baseDamage * 2 / 3 ? 1 : baseMp < baseHp / 2 ? 2 : 0;
        spendPotential(index);
        if (equippedTier < level / 10) {
            equippedTier = level / 10;
            for (int slot : new int[]{ItemType.TYPE_AO, ItemType.TYPE_QUAN, ItemType.TYPE_GANG, ItemType.TYPE_GIAY}) {
                ItemTemplate best = equipment(slot);
                if (best != null && (itemsBody[slot] == null || itemsBody[slot].template.levelRequire < best.levelRequire)) {
                    supply(best.id, 1);
                    useBagItem(best.id);
                }
            }
        }
        if (level >= 12 && disciple == null) {
            addDisciple();
        }
        if (disciple != null && !disciple.isDead()) {
            if (disciple.stamina < 15) {
                disciple.stamina = disciple.getMaxStamina();
            }
            int stat = disciple.baseHp < disciple.baseDamage ? 1 : 0;
            if (disciple.potential >= disciple.getPotentialToUp(stat, 3)) {
                upBasePointForDisciple(stat, 3);
            }
        }
        if (level >= 20 && pet == null) {
            equipPet();
        }
        if (pet != null && (!pet.isDead() || System.currentTimeMillis() - pet.timeDie > 10_000)) {
            boolean needsEnter = pet.isDead() || pet.zone != zone || pet.stamina == 0;
            pet.isDie = false;
            pet.stamina = pet.getMaxStamina();
            if (needsEnter) {
                pet.refreshInfo();
                pet.hp = pet.maxHp;
                pet.followMaster();
                zone.enter(pet);
            }
            int targetLevel = Math.min(Pet.MAX_LEVEL, 1 + (level - 20) / 5);
            if (!pet.isDead() && pet.getUpgrade() < targetLevel) {
                supply(ItemName.TRAI_DUA_EXP, 1);
                useBagItem(ItemName.TRAI_DUA_EXP);
            }
        }
        if (level >= 30 && !crafted) {
            craft();
        }
    }

    private ItemTemplate equipment(int type) {
        return ItemManager.getInstance().itemTemplates.values().stream().filter(template -> template.type == type
                && template.isMaster && template.levelRequire <= level
                && (template.gender == gender || template.gender == -1) && template.levelRequire > 0)
                .max(Comparator.comparingInt((ItemTemplate template) -> template.levelRequire)
                        .thenComparingInt(template -> -template.id)).orElse(null);
    }

    private void upgradeSkill(Skill skill) {
        if (skill.level >= skill.template.maxLevel[0] || pointSkill <= 0 || level < skill.template.levelRequire[0]) {
            return;
        }
        int[] materials = skill.getQuantityItem();
        supply(ItemName.BI_KIP_KY_NANG, materials[0]);
        supply(ItemName.LOI_KI_NANG, materials[1]);
        withMessage(new byte[]{(byte) skill.template.id}, this::upSkillPoint);
    }

    private void spendPotential(int stat) {
        int points = 1;
        for (int amount : new int[]{20, 5}) {
            if (potential >= getPotentialToUp(stat, amount)) {
                points = amount;
                break;
            }
        }
        if (potential >= getPotentialToUp(stat, points)) {
            withMessage(ByteBuffer.allocate(3).put((byte) stat).putShort((short) points).array(), this::upBasePoint);
        }
    }

    private void enhance(int slot) {
        ItemTemplate template = equipment(slot);
        if (template == null || getCountItemBagEmpty() < 2) {
            return;
        }
        supply(template.id, 1);
        supply(ItemName.DA_1, 100);
        int item = bagIndex(template.id);
        int stone = bagIndex(ItemName.DA_1);
        if (item >= 0 && stone >= 0) {
            xuKhoa = Math.max(xuKhoa, 100_000);
            UpgradeManager.getInstance().upgrades.get(UpgradeType.UPGRADE_ITEM)
                    .confirmUpgrade(this, new Object[]{UpgradeItem.UPGRADE_NORMAL, new int[]{item, stone}, 1});
            useBagItem(template.id);
        }
    }

    private void craft() {
        if (getCountItemBagEmpty() < 2) {
            return;
        }
        int material = ItemName.MANH_GANG_3X;
        var recipe = EquipCrafting3x.ITEM_CRAFTING.get(material);
        int result = recipe.value[gender];
        if (!ItemManager.getInstance().itemTemplates.containsKey(result)) {
            return;
        }
        supply(material, 499);
        int index = bagIndex(material);
        if (index >= 0) {
            xu = Math.max(xu, recipe.key);
            UpgradeManager.getInstance().upgrades.get(UpgradeType.EQUIP_CRAFTING_3X)
                    .confirmUpgrade(this, new Object[]{index});
            crafted = bagIndex(result) >= 0;
            if (crafted) {
                useBagItem(result);
            }
        }
    }

    private void addDisciple() {
        DiscipleData profile = new DiscipleData();
        profile.id = -id;
        profile.name = "Đệ tử kiểm thử";
        profile.gender = gender;
        profile.type = 0;
        profile.status = DiscipleStatus.FOLLOW;
        profile.baseInfo = "{\"damage\":10,\"hp\":5,\"mp\":5,\"constitution\":5}";
        profile.mapInfo = "{\"hp\":100,\"mp\":100,\"stamina\":100}";
        profile.powerInfo = "{\"power\":1,\"potential\":1,\"level\":1,\"limit_level\":40}";
        profile.itemsBody = Utils.getJsonArrayItem(new Item[DEFAULT_BODY]);
        profile.itemsOther = Utils.getJsonArrayItem(new Item[DEFAULT_BODY]);
        profile.skillsInfo = "[{\"id\":" + (SkillName.KARAK_DISCIPLE + gender)
                + ",\"level\":1,\"upgrade\":0,\"point\":0,\"time_can_use\":0}]";
        disciple = new Disciple(profile, this);
        disciple.refreshInfo();
        disciple.refreshPart();
        disciple.followMaster();
        zone.enter(disciple);
    }

    @Override
    public void createDisciple(int race, int type) {
        if (disciple == null && zone != null) {
            addDisciple();
        }
    }

    @Override
    public void nextTask() {
        if (taskMain != null && !TaskManager.getInstance().taskTemplates.containsKey(taskMain.template.id + 1)) {
            clearItemTask();
            taskMain = null;
        } else {
            super.nextTask();
        }
    }

    private void equipPet() {
        ItemTemplate template = ItemManager.getInstance().itemTemplates.get(ItemName.PET_HAN_LONG);
        if (template == null || level < template.levelRequire) {
            return;
        }
        supply(template.id, 1);
        int index = bagIndex(template.id);
        if (index >= 0 && MonsterManager.getInstance().monsterTemplates
                .containsKey(template.mount - 1 + itemsBag[index].getParam(67))) {
            useBagItem(template.id);
        }
    }

    private int bagIndex(int templateId) {
        for (int i = 0; i < itemsBag.length; i++) {
            if (itemsBag[i] != null && itemsBag[i].template.id == templateId) {
                return i;
            }
        }
        return -1;
    }

    private void supply(int id, int amount) {
        int missing = amount - getQuantityItemInBag(id);
        if (missing > 0 && ItemManager.getInstance().itemTemplates.containsKey(id)) {
            addItem(ItemManager.getInstance().createItem(id, missing, true));
        }
    }

    private void useBagItem(int templateId) {
        int index = bagIndex(templateId);
        if (index >= 0) {
            withMessage(new byte[]{ItemActionName.USE_ITEM, (byte) index}, this::itemAction);
        }
    }

    private void withMessage(byte[] data, java.util.function.Consumer<Message> action) {
        Message message = new Message((byte) 0, data);
        try {
            action.accept(message);
        } finally {
            message.cleanup();
        }
    }

    private TaskStepTemplate step() {
        return taskMain != null && taskMain.template != null && taskMain.index < taskMain.template.steps.length
                ? taskMain.template.steps[taskMain.index] : null;
    }

    private String taskLabel() {
        TaskStepTemplate current = step();
        return current == null ? "Đã hết nhiệm vụ" : "#" + taskMain.template.id + " · " + current.name;
    }

    private BotManager.RuntimeState snapshot() {
        Zone area = zone;
        return new BotManager.RuntimeState(level, area == null ? null : area.map.template.id,
                area == null ? null : area.id, taskLabel(), action, hp, maxHp,
                disciple != null, pet != null, crafted);
    }

    BotManager.RuntimeState runtime() {
        return state;
    }

    @Override
    public void refreshPart() {
        super.refreshPart();
        if (config.head() >= 0) {
            head = config.head();
        }
        if (config.body() >= 0) {
            body = config.body();
        }
    }

    @Override
    public void injure(Entity attacker, long damage, boolean critical, boolean strikeBack) {
        if (!stopped && zone != null && attacker != null && attacker.zone == zone && !attacker.isPlayer()) {
            super.injure(attacker, damage, critical, strikeBack);
        }
    }

    @Override
    public void upPointWeekly(PointWeeklyType type, long point) {
        // Test actor progress does not enter player rankings or reward tables.
    }

    @Override
    public void saveData(boolean offline) {
        // A bot is never a persistent player profile.
    }

    private static long chatDelay() {
        return ThreadLocalRandom.current().nextLong(120_000, 240_001);
    }

    private static final class BotSession extends Session {
        // AreaService sends a few zone packets directly to Session. Keep a sink
        // without a real connection, sender thread or entry in SessionManager.
        BotSession(TrainingBot bot) throws IOException {
            super(new Socket() {
                @Override public void setTcpNoDelay(boolean enabled) {}
                @Override public InputStream getInputStream() { return InputStream.nullInputStream(); }
                @Override public OutputStream getOutputStream() { return OutputStream.nullOutputStream(); }
            }, "nro-bot");
            SessionManager.getInstance().removeSession(this);
            setPlayer(bot);
            version = Server.VERSION;
        }

        @Override public void start() {}
        @Override public void sendMessage(Message message) {}
        @Override public void close() {}
        @Override public void disconnect() {}
    }
}
