<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $table = 'transfers';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create($this->table, function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('transfer_no')->unique()->comment('交易單號');
            $table->foreignId('player_id')->comment('玩家id')->constrained('players');
            $table->string('vendor', 30)->comment('平台代號');
            $table->string('direction', 5)->comment('交易類型');
            $table->decimal('amount', 16, 2)->comment('交易額度');
            $table->string('status', 15)->comment('交易狀態');
            $table->unsignedTinyInteger('check_attempts')->default(0)->comment('交易檢查次數');
            $table->dateTime('next_check_at')->nullable()->comment('下次檢查時間');
            $table->text('last_error')->nullable()->comment('最後錯誤訊息');
            $table->timestamps();
            $table->index(['status', 'next_check_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists($this->table);
    }
};
