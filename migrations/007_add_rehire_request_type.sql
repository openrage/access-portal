-- 007_add_rehire_request_type.sql
DO $$
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM pg_type t
    JOIN pg_enum e ON t.oid = e.enumtypid
    WHERE t.typname = 'hr_request_type'
      AND e.enumlabel = 'rehire'
  ) THEN
    ALTER TYPE hr_request_type ADD VALUE 'rehire';
  END IF;
END $$;
