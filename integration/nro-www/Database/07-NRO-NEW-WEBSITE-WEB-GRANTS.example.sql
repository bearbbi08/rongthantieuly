-- Replace the database name, user and host with those used by the NRO website.
-- Run after 02-USER-WEB.example.sql and 06-NRO-NEW-WEBSITE.sql.
GRANT SELECT, INSERT, UPDATE (body,anonymous,edited_at,removed_at) ON rto.nro_web_forum_post TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, DELETE ON rto.nro_web_forum_like TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON rto.nro_web_shop_offer TO 'nro_web'@'127.0.0.1';

GRANT SELECT (description,level_require,gender,icon_id), UPDATE (name,description,level_require,max_quantity,is_up)
    ON rto.rto_item_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE (option_id,param), DELETE ON rto.rto_item_option TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name) ON rto.rto_item_option_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name,type,planet,min_zone,max_zone,max_player), UPDATE (name,min_zone,max_zone,max_player)
    ON rto.rto_map_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,map_id,monster_id) ON rto.rto_map_monster TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,map_id,npc_id,x,y) ON rto.rto_map_npc TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name) ON rto.rto_npc_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name,hp,level,damage,type_move), UPDATE (name,hp,level,damage)
    ON rto.rto_monster_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name,hp,level,damage,is_auto_respawn), UPDATE (name,hp,level,damage,is_auto_respawn)
    ON rto.rto_boss_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name,min,max,price_coin,price_diamond,gender,skill_template_id,icon),
    UPDATE (name,min,max,price_coin,price_diamond)
    ON rto.rto_intrinsic_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,name,power) ON rto.rto_level TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id,server,player_id,target_id,target_name,type,item_receive,item_send,xu_receive,xu_send,map_id,zone_id,create_time)
    ON rto.rto_history_trade TO 'nro_web'@'127.0.0.1';
