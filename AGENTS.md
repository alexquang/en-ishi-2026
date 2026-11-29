# Project Workflow Rules (`en-ishi-2026`)

## Automatic Git Commit & Push
- Sau khi hoàn thành bất kỳ thay đổi code, sửa lỗi hoặc cập nhật cấu hình nào theo yêu cầu của người dùng trong workspace `/data/projects/en-ishi-2026`, luôn tự động thực hiện trọn gói quy trình Git mà không cần chờ người dùng nhắc riêng:
  1. Kiểm tra `git --no-optional-locks status -sb` và `git --no-optional-locks diff` để đảm bảo chỉ stage đúng các file liên quan (tuyệt đối không commit file nhạy cảm `.env`, log rác, hoặc file lạ như `.cache.php`).
  2. Stage các thay đổi (`git add`), tạo commit với message ngắn gọn, rõ nghĩa (`git commit -m "..."`), và đẩy thẳng lên nhánh hiện tại trên GitHub (`git push`).
- Chỉ bỏ qua bước tự động commit/push khi người dùng nói rõ chưa muốn commit hoặc chỉ yêu cầu kiểm tra/đọc code mà không có thay đổi file.
