-- Каскадное удаление окон вместе с услугой
ALTER TABLE tu_slots DROP FOREIGN KEY fk_sl_sv;
ALTER TABLE tu_slots ADD CONSTRAINT fk_sl_sv FOREIGN KEY (service_id) REFERENCES tu_services(id) ON DELETE CASCADE;
