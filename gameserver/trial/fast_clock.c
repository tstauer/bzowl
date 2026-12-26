/* Lets a program live faster: every clock runs SPEED times as fast from its start on,
   and the time of day starts OFFSET seconds away from now. */
#define _GNU_SOURCE
#include <stdlib.h>
#include <sys/syscall.h>
#include <sys/time.h>
#include <time.h>
#include <unistd.h>
static double start[2], speed = 1, offset = 0;
static double real(clockid_t c) { struct timespec t; syscall(SYS_clock_gettime, c, &t); return t.tv_sec + t.tv_nsec / 1e9; }
__attribute__((constructor)) static void init(void)
{
    if (getenv("SPEED")) speed = atof(getenv("SPEED"));
    if (getenv("OFFSET")) offset = atof(getenv("OFFSET"));
    start[0] = real(CLOCK_REALTIME); start[1] = real(CLOCK_MONOTONIC);
}
static double fast(clockid_t c) { int m = c == CLOCK_MONOTONIC || c == CLOCK_MONOTONIC_RAW || c == CLOCK_BOOTTIME; double s = start[m]; return s + (m ? 0 : offset) + (real(m ? CLOCK_MONOTONIC : CLOCK_REALTIME) - s) * speed; }
int clock_gettime(clockid_t c, struct timespec *t)
{
    if (c == CLOCK_PROCESS_CPUTIME_ID || c == CLOCK_THREAD_CPUTIME_ID) return syscall(SYS_clock_gettime, c, t);
    double now = fast(c); t->tv_sec = (time_t) now; t->tv_nsec = (long) ((now - t->tv_sec) * 1e9); return 0;
}
int gettimeofday(struct timeval *t, void *z) { (void) z; double now = fast(CLOCK_REALTIME); t->tv_sec = (time_t) now; t->tv_usec = (long) ((now - t->tv_sec) * 1e6); return 0; }
time_t time(time_t *t) { time_t now = (time_t) fast(CLOCK_REALTIME); if (t) *t = now; return now; }
